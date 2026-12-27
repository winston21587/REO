<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Protocol;
use App\Services\DocumentGeneratorService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly DocumentGeneratorService $documents,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->extractFilters($request);
        $baseQuery = $this->buildFilteredQuery($filters);

        // Fetch lightweight dataset for 100% SQLite + MySQL 8 portable aggregations
        $records = (clone $baseQuery)
            ->with(['researcher.college'])
            ->get([
                'id',
                'researcher_id',
                'project_type',
                'category_fee_snapshot',
                'status',
                'review_type',
                'or_status',
                'created_at',
                'approved_at',
            ]);

        // Canonical ProtocolStatus counts (zero legacy drift)
        $statusCounts = [];
        foreach (ProtocolStatus::cases() as $statusCase) {
            $statusCounts[$statusCase->value] = 0;
        }

        // Canonical ReviewType counts
        $reviewTypeCounts = [];
        foreach (ReviewType::cases() as $typeCase) {
            $reviewTypeCounts[$typeCase->value] = 0;
        }

        $verifiedRevenue = 0.0;
        $pendingRevenue = 0.0;
        $unsubmittedRevenue = 0.0;
        $verifiedOrCount = 0;
        $rejectedOrCount = 0;
        $turnaroundDays = [];
        $collegeMap = [];

        foreach ($records as $record) {
            $statusKey = $record->status->value;
            $statusCounts[$statusKey] = ($statusCounts[$statusKey] ?? 0) + 1;

            $reviewKey = $record->review_type->value;
            $reviewTypeCounts[$reviewKey] = ($reviewTypeCounts[$reviewKey] ?? 0) + 1;

            $fee = (float) $record->category_fee_snapshot;
            match ($record->or_status) {
                OrStatus::Verified => (function () use (&$verifiedRevenue, &$verifiedOrCount, $fee): void {
                    $verifiedRevenue += $fee;
                    $verifiedOrCount++;
                })(),
                OrStatus::Pending => $pendingRevenue += $fee,
                OrStatus::Unsubmitted => $unsubmittedRevenue += $fee,
                OrStatus::Rejected => $rejectedOrCount++,
            };

            if ($record->status === ProtocolStatus::Approved && $record->created_at && $record->approved_at) {
                $turnaroundDays[] = max(0, $record->created_at->diffInDays($record->approved_at));
            }

            $collegeName = $record->researcher?->resolved_college_name ?: 'External / Unspecified';
            $collegeMap[$collegeName] = ($collegeMap[$collegeName] ?? 0) + 1;
        }

        arsort($collegeMap);

        // Portable 12-month submission vs approval buckets
        $endMonth = ! empty($filters['date_to'])
            ? Carbon::parse($filters['date_to'])->startOfMonth()
            : now()->startOfMonth();
        $startMonth = ! empty($filters['date_from'])
            ? Carbon::parse($filters['date_from'])->startOfMonth()
            : $endMonth->copy()->subMonths(11);

        if ($startMonth->greaterThan($endMonth)) {
            $startMonth = $endMonth->copy()->subMonths(11);
        }

        // Cap monthly chart range to 24 months max for readability
        if ($startMonth->diffInMonths($endMonth) > 23) {
            $startMonth = $endMonth->copy()->subMonths(23);
        }

        $monthBuckets = [];
        $cursor = $startMonth->copy();
        while ($cursor->lessThanOrEqualTo($endMonth)) {
            $key = $cursor->format('Y-m');
            $monthBuckets[$key] = [
                'label' => $cursor->format('M Y'),
                'submissions' => 0,
                'approvals' => 0,
            ];
            $cursor->addMonth();
        }

        foreach ($records as $record) {
            if ($record->created_at) {
                $k = $record->created_at->format('Y-m');
                if (isset($monthBuckets[$k])) {
                    $monthBuckets[$k]['submissions']++;
                }
            }
            if ($record->approved_at) {
                $ak = $record->approved_at->format('Y-m');
                if (isset($monthBuckets[$ak])) {
                    $monthBuckets[$ak]['approvals']++;
                }
            }
        }

        $totalCount = $records->count();
        $approvedCount = $statusCounts[ProtocolStatus::Approved->value];
        $disapprovedCount = $statusCounts[ProtocolStatus::Disapproved->value];
        $withdrawnCount = $statusCounts[ProtocolStatus::Withdrawn->value];
        $activeCount = max(0, $totalCount - $approvedCount - $disapprovedCount - $withdrawnCount);

        $kpis = [
            'total' => $totalCount,
            'active' => $activeCount,
            'approved' => $approvedCount,
            'disapproved' => $disapprovedCount,
            'pending_intake' => $statusCounts[ProtocolStatus::PendingIntake->value]
                + $statusCounts[ProtocolStatus::IncompleteResubmitted->value],
            'under_review' => $statusCounts[ProtocolStatus::UnderReview->value]
                + $statusCounts[ProtocolStatus::ReviewingRevisions->value],
            'ready_for_chair' => $statusCounts[ProtocolStatus::ReadyForChairDecision->value],
            'avg_turnaround_days' => count($turnaroundDays) > 0
                ? round(array_sum($turnaroundDays) / count($turnaroundDays), 1)
                : 0.0,
        ];

        $feeSummary = [
            'verified_revenue' => round($verifiedRevenue, 2),
            'pending_revenue' => round($pendingRevenue, 2),
            'unsubmitted_revenue' => round($unsubmittedRevenue, 2),
            'verified_or_count' => $verifiedOrCount,
            'rejected_or_count' => $rejectedOrCount,
        ];

        $chartData = [
            'monthly' => [
                'labels' => array_values(array_column($monthBuckets, 'label')),
                'submissions' => array_values(array_column($monthBuckets, 'submissions')),
                'approvals' => array_values(array_column($monthBuckets, 'approvals')),
            ],
            'status' => [
                'keys' => array_map(static fn (ProtocolStatus $s) => $s->value, ProtocolStatus::cases()),
                'labels' => array_map(static fn (ProtocolStatus $s) => $s->label(), ProtocolStatus::cases()),
                'data' => array_map(static fn (ProtocolStatus $s) => $statusCounts[$s->value], ProtocolStatus::cases()),
            ],
            'reviewType' => [
                'keys' => array_map(static fn (ReviewType $t) => $t->value, ReviewType::cases()),
                'labels' => array_map(static fn (ReviewType $t) => $t->label(), ReviewType::cases()),
                'data' => array_map(static fn (ReviewType $t) => $reviewTypeCounts[$t->value], ReviewType::cases()),
            ],
            'colleges' => [
                'labels' => array_slice(array_keys($collegeMap), 0, 10),
                'data' => array_slice(array_values($collegeMap), 0, 10),
            ],
        ];

        $protocols = $baseQuery
            ->with([
                'researcher.user',
                'researcher.college',
                'reviewerAssignments.reviewer',
                'agendaItems.meeting',
            ])
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('secretariat.analytics', [
            'kpis' => $kpis,
            'statusCounts' => $statusCounts,
            'reviewTypeCounts' => $reviewTypeCounts,
            'feeSummary' => $feeSummary,
            'collegeBreakdown' => $collegeMap,
            'chartData' => $chartData,
            'protocols' => $protocols,
            'filters' => $filters,
            'colleges' => College::orderBy('name')->get(),
            'statuses' => ProtocolStatus::cases(),
            'reviewTypes' => ReviewType::cases(),
            'projectTypes' => ['Funded Research', 'Course Requirement', 'Other'],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $this->extractFilters($request);
        $query = $this->buildFilteredQuery($filters)
            ->with([
                'researcher.user',
                'researcher.college',
                'reviewerAssignments.reviewer',
                'agendaItems.meeting',
            ])
            ->orderByDesc('created_at');

        $filename = 'WMSU_REO_Analytics_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for Microsoft Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Protocol Code',
                'REO Clearance Code',
                'Study Title',
                'Principal Investigator',
                'College / Affiliation',
                'Project Type',
                'Category',
                'Review Fee (PHP)',
                'OR Number',
                'OR Status',
                'Review Type',
                'Status',
                'Primary Reviewer',
                'First Meeting Date',
                'Chair Decision',
                'Date Submitted',
                'Date Approved',
                'Valid Until',
            ]);

            $query->chunk(200, function ($protocols) use ($out): void {
                foreach ($protocols as $protocol) {
                    $primaryReviewer = $protocol->reviewerAssignments
                        ->sortBy('blind_slot_number')
                        ->first()?->reviewer?->full_name ?? 'Unassigned';

                    $firstMeeting = $protocol->agendaItems
                        ->map(static fn ($item) => $item->meeting)
                        ->filter()
                        ->sortBy('meeting_date')
                        ->first();

                    $meetingDate = $firstMeeting?->meeting_date
                        ? $firstMeeting->meeting_date->format('Y-m-d')
                        : ($protocol->review_type === ReviewType::FullBoard ? 'Unscheduled' : 'N/A');

                    fputcsv($out, [
                        $this->csvSafe($protocol->protocol_code ?: $protocol->display_code),
                        $this->csvSafe($protocol->reoc_code ?? ''),
                        $this->csvSafe($protocol->study_title),
                        $this->csvSafe($protocol->researcher?->user?->full_name ?? 'Unknown'),
                        $this->csvSafe($protocol->researcher?->resolved_college_name ?? 'External'),
                        $this->csvSafe($protocol->project_type),
                        $this->csvSafe($protocol->category_name_snapshot),
                        number_format((float) $protocol->category_fee_snapshot, 2, '.', ''),
                        $this->csvSafe($protocol->or_number ?? ''),
                        $this->csvSafe($protocol->or_status->label()),
                        $this->csvSafe($protocol->review_type->label()),
                        $this->csvSafe($protocol->status->label()),
                        $this->csvSafe($primaryReviewer),
                        $this->csvSafe($meetingDate),
                        $this->csvSafe($protocol->chair_decision ? str_replace('_', ' ', ucfirst($protocol->chair_decision)) : 'Pending'),
                        $protocol->created_at?->format('Y-m-d') ?? '',
                        $protocol->approved_at?->format('Y-m-d') ?? '',
                        $protocol->expires_at?->format('Y-m-d') ?? '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function exportDocx(Request $request): BinaryFileResponse|RedirectResponse
    {
        $filters = $this->extractFilters($request);

        $protocols = $this->buildFilteredQuery($filters)
            ->with([
                'researcher.user',
                'researcher.college',
                'reviewerAssignments.reviewer',
                'agendaItems.meeting',
            ])
            ->orderByDesc('created_at')
            ->get();

        try {
            $filePath = $this->documents->exportAnalyticsWord($protocols);
            $downloadName = 'WMSU_REO_Protocol_Report_' . now()->format('Ymd_His') . '.docx';

            return response()
                ->download($filePath, $downloadName, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return back()->with('error', 'Unable to generate Word analytics report: ' . $e->getMessage());
        }
    }

    /**
     * @return array{
     *     date_from: ?string,
     *     date_to: ?string,
     *     review_type: string,
     *     status: string,
     *     college_id: ?int,
     *     project_type: string
     * }
     */
    private function extractFilters(Request $request): array
    {
        $dateFrom = $request->filled('date_from') ? $this->parseDateOrNull((string) $request->query('date_from')) : null;
        $dateTo = $request->filled('date_to') ? $this->parseDateOrNull((string) $request->query('date_to')) : null;

        $reviewType = (string) $request->query('review_type', '');
        if (! in_array($reviewType, ReviewType::values(), true)) {
            $reviewType = '';
        }

        $status = (string) $request->query('status', '');
        if (! in_array($status, ProtocolStatus::values(), true)) {
            $status = '';
        }

        $projectType = (string) $request->query('project_type', '');
        if (! in_array($projectType, ['Funded Research', 'Course Requirement', 'Other'], true)) {
            $projectType = '';
        }

        $collegeId = $request->filled('college_id') ? (int) $request->query('college_id') : null;

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'review_type' => $reviewType,
            'status' => $status,
            'college_id' => $collegeId ?: null,
            'project_type' => $projectType,
        ];
    }

    /**
     * @param  array{date_from: ?string, date_to: ?string, review_type: string, status: string, college_id: ?int, project_type: string}  $filters
     */
    private function buildFilteredQuery(array $filters): Builder
    {
        $query = Protocol::query();

        if ($filters['date_from'] !== null) {
            $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }

        if ($filters['date_to'] !== null) {
            $query->where('created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        if ($filters['review_type'] !== '') {
            $query->where('review_type', $filters['review_type']);
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['project_type'] !== '') {
            $query->where('project_type', $filters['project_type']);
        }

        if ($filters['college_id'] !== null) {
            $collegeId = $filters['college_id'];
            $query->whereHas('researcher', static fn (Builder $rq) => $rq->where('college_id', $collegeId));
        }

        return $query;
    }

    private function parseDateOrNull(string $raw): ?string
    {
        try {
            return Carbon::parse($raw)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Neutralize spreadsheet CSV formula injection (=, +, -, @, tab, CR).
     */
    private function csvSafe(?string $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }
}
