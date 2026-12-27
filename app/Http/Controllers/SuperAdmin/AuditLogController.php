<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Protocol;
use App\Models\ProtocolAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $actionFilter = trim((string) $request->query('action', ''));
        $roleFilter = strtolower(trim((string) $request->query('role', '')));
        if ($roleFilter !== '' && ! in_array($roleFilter, UserRole::values(), true)) {
            $roleFilter = '';
        }

        $dateFrom = $this->parseDateFilter($request->query('date_from'));
        $dateTo = $this->parseDateFilter($request->query('date_to'));
        $protocolCode = trim((string) $request->query('protocol_code', ''));
        $search = trim((string) $request->query('search', ''));

        $logsQuery = ProtocolAuditLog::query()
            ->with([
                'protocol' => fn ($q) => $q->withTrashed()->select(['id', 'protocol_code', 'reoc_code', 'study_title', 'status']),
                'actor' => fn ($q) => $q->withTrashed()->select(['id', 'first_name', 'middle_name', 'last_name', 'email', 'role']),
            ]);

        if ($actionFilter !== '') {
            $logsQuery->where('action', $actionFilter);
        }

        if ($roleFilter !== '') {
            $logsQuery->whereHas('actor', fn ($q) => $q->withTrashed()->where('role', $roleFilter));
        }

        if ($dateFrom !== null) {
            $logsQuery->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== null) {
            $logsQuery->whereDate('created_at', '<=', $dateTo);
        }

        if ($protocolCode !== '') {
            $likeCode = '%' . $protocolCode . '%';
            $logsQuery->whereHas('protocol', function ($q) use ($likeCode): void {
                $q->withTrashed()
                    ->where('protocol_code', 'like', $likeCode)
                    ->orWhere('reoc_code', 'like', $likeCode)
                    ->orWhere('study_title', 'like', $likeCode);
            });
        }

        if ($search !== '') {
            $likeSearch = '%' . $search . '%';
            $logsQuery->where(function ($sub) use ($likeSearch): void {
                $sub->where('description', 'like', $likeSearch)
                    ->orWhere('action', 'like', $likeSearch)
                    ->orWhereHas('actor', function ($actorQ) use ($likeSearch): void {
                        $actorQ->withTrashed()
                            ->where('first_name', 'like', $likeSearch)
                            ->orWhere('last_name', 'like', $likeSearch)
                            ->orWhere('email', 'like', $likeSearch);
                    });
            });
        }

        $logs = $logsQuery->latest('id')->paginate(25)->withQueryString();

        $availableActions = ProtocolAuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        // Read-only governance KPIs (100% SQLite & MySQL 8 portable)
        $statusCounts = Protocol::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $countStatus = static fn (ProtocolStatus $s): int => (int) ($statusCounts[$s->value] ?? 0);

        $totalProtocols = (int) $statusCounts->sum();
        $approvedProtocols = $countStatus(ProtocolStatus::Approved);
        $disapprovedProtocols = $countStatus(ProtocolStatus::Disapproved);
        $withdrawnProtocols = $countStatus(ProtocolStatus::Withdrawn);

        $userRoleCounts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $kpis = [
            'total_protocols' => $totalProtocols,
            'active_protocols' => max(0, $totalProtocols - $approvedProtocols - $disapprovedProtocols - $withdrawnProtocols),
            'pending_intake' => $countStatus(ProtocolStatus::PendingIntake)
                + $countStatus(ProtocolStatus::Incomplete)
                + $countStatus(ProtocolStatus::IncompleteResubmitted),
            'under_review' => $countStatus(ProtocolStatus::UnderReview)
                + $countStatus(ProtocolStatus::ReviewingRevisions),
            'ready_for_chair' => $countStatus(ProtocolStatus::AwaitingClassification)
                + $countStatus(ProtocolStatus::ReadyForChairDecision),
            'approved_protocols' => $approvedProtocols,
            'disapproved_protocols' => $disapprovedProtocols,
            'total_users' => (int) $userRoleCounts->sum(),
            'active_users' => User::query()->where('is_active', true)->count(),
            'users_by_role' => [
                'super_admin' => (int) ($userRoleCounts[UserRole::SuperAdmin->value] ?? 0),
                'admin' => (int) ($userRoleCounts[UserRole::Admin->value] ?? 0),
                'chair' => (int) ($userRoleCounts[UserRole::Chair->value] ?? 0),
                'reviewer' => (int) ($userRoleCounts[UserRole::Reviewer->value] ?? 0),
                'researcher' => (int) ($userRoleCounts[UserRole::Researcher->value] ?? 0),
            ],
            'total_audit_events' => ProtocolAuditLog::query()->count(),
        ];

        // Read-only verified OR revenue summary (optional date range applied cleanly)
        $verifiedQuery = Protocol::query()->where('or_status', OrStatus::Verified->value);
        $pendingQuery = Protocol::query()->where('or_status', OrStatus::Pending->value);
        $rejectedQuery = Protocol::query()->where('or_status', OrStatus::Rejected->value);

        if ($dateFrom !== null) {
            $verifiedQuery->whereDate('or_verified_at', '>=', $dateFrom);
            $pendingQuery->whereDate('created_at', '>=', $dateFrom);
            $rejectedQuery->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo !== null) {
            $verifiedQuery->whereDate('or_verified_at', '<=', $dateTo);
            $pendingQuery->whereDate('created_at', '<=', $dateTo);
            $rejectedQuery->whereDate('created_at', '<=', $dateTo);
        }

        $revenueByClassification = (clone $verifiedQuery)
            ->selectRaw('project_type, COUNT(*) as count, COALESCE(SUM(category_fee_snapshot), 0) as total')
            ->groupBy('project_type')
            ->orderBy('project_type')
            ->get()
            ->map(static fn ($row): array => [
                'classification' => (string) ($row->project_type ?: 'Unspecified'),
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ])
            ->values()
            ->all();

        $recentVerifiedReceipts = (clone $verifiedQuery)
            ->with([
                'orVerifier:id,first_name,middle_name,last_name',
                'researcher.user:id,first_name,middle_name,last_name',
            ])
            ->latest('or_verified_at')
            ->limit(10)
            ->get([
                'id',
                'protocol_code',
                'reoc_code',
                'researcher_id',
                'study_title',
                'project_type',
                'category_name_snapshot',
                'category_fee_snapshot',
                'or_number',
                'or_verified_by',
                'or_verified_at',
            ]);

        $revenueSummary = [
            'verified_total' => (float) (clone $verifiedQuery)->sum('category_fee_snapshot'),
            'verified_count' => (clone $verifiedQuery)->count(),
            'pending_total' => (float) (clone $pendingQuery)->sum('category_fee_snapshot'),
            'pending_count' => (clone $pendingQuery)->count(),
            'rejected_count' => (clone $rejectedQuery)->count(),
            'by_classification' => $revenueByClassification,
            'recent_verified_receipts' => $recentVerifiedReceipts,
        ];

        return view('super_admin.audit_logs', [
            'logs' => $logs,
            'availableActions' => $availableActions,
            'roles' => UserRole::cases(),
            'filters' => [
                'action' => $actionFilter,
                'role' => $roleFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'protocol_code' => $protocolCode,
                'search' => $search,
            ],
            'kpis' => $kpis,
            'revenueSummary' => $revenueSummary,
        ]);
    }

    private function parseDateFilter(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $trimmed)?->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
