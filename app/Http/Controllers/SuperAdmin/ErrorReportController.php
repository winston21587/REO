<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ErrorReport;
use App\Models\ProtocolAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ErrorReportController extends Controller
{
    public function index(Request $request): View
    {
        $statusFilter = strtolower(trim((string) $request->query('status', 'all')));
        if (! in_array($statusFilter, array_merge(['all'], ErrorReport::STATUSES), true)) {
            $statusFilter = 'all';
        }

        $httpStatusFilter = strtolower(trim((string) $request->query('http_status', 'all')));
        if (! in_array($httpStatusFilter, ['all', '500', '419', '404', '403', 'other'], true)) {
            $httpStatusFilter = 'all';
        }

        $search = trim((string) $request->query('search', ''));

        $query = ErrorReport::query()
            ->with([
                'user:id,first_name,middle_name,last_name,email,role',
                'resolver:id,first_name,middle_name,last_name,email',
            ]);

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($httpStatusFilter === 'other') {
            $query->whereNotIn('http_status', [500, 419, 404, 403]);
        } elseif ($httpStatusFilter !== 'all') {
            $query->where('http_status', (int) $httpStatusFilter);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('reference_code', 'like', $like)
                    ->orWhere('url', 'like', $like)
                    ->orWhere('route_name', 'like', $like)
                    ->orWhere('exception_class', 'like', $like)
                    ->orWhere('error_message', 'like', $like)
                    ->orWhere('user_notes', 'like', $like)
                    ->orWhereHas('user', function ($userQ) use ($like): void {
                        $userQ->withTrashed()
                            ->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $reports = $query
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $statusCounts = ErrorReport::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $kpis = [
            'open' => (int) ($statusCounts[ErrorReport::STATUS_OPEN] ?? 0),
            'acknowledged' => (int) ($statusCounts[ErrorReport::STATUS_ACKNOWLEDGED] ?? 0),
            'resolved' => (int) ($statusCounts[ErrorReport::STATUS_RESOLVED] ?? 0),
            'total' => (int) $statusCounts->sum(),
        ];

        // Support direct notification deep-linking (?report={id}) into the Debug Inspector Drawer
        $selectedReport = null;
        $requestedReportId = $request->query('report');
        if (is_scalar($requestedReportId) && ctype_digit((string) $requestedReportId)) {
            $selectedReport = ErrorReport::query()
                ->with([
                    'user:id,first_name,middle_name,last_name,email,role',
                    'resolver:id,first_name,middle_name,last_name,email',
                ])
                ->find((int) $requestedReportId);
        }

        return view('super_admin.error_reports', [
            'reports' => $reports,
            'kpis' => $kpis,
            'selectedReport' => $selectedReport,
            'filters' => [
                'status' => $statusFilter,
                'http_status' => $httpStatusFilter,
                'search' => $search,
            ],
        ]);
    }

    public function update(Request $request, ErrorReport $errorReport): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:open,acknowledged,resolved'],
            'resolution_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $actor = $request->user();
        $previousStatus = $errorReport->status;
        $nextStatus = (string) $validated['status'];
        $resolutionNotes = isset($validated['resolution_notes']) && trim((string) $validated['resolution_notes']) !== ''
            ? trim((string) $validated['resolution_notes'])
            : null;

        DB::transaction(function () use ($request, $actor, $errorReport, $previousStatus, $nextStatus, $resolutionNotes): void {
            $payload = [
                'status' => $nextStatus,
                'resolution_notes' => $resolutionNotes,
            ];

            if ($nextStatus === ErrorReport::STATUS_RESOLVED) {
                $payload['resolved_by'] = $actor?->id;
                $payload['resolved_at'] = $errorReport->resolved_at ?? now();
            } else {
                $payload['resolved_by'] = null;
                $payload['resolved_at'] = null;
            }

            $errorReport->update($payload);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'error_report_updated',
                'from_status' => $previousStatus,
                'to_status' => $nextStatus,
                'description' => sprintf(
                    'Updated crash report %s status from %s to %s.',
                    $errorReport->reference_code,
                    $previousStatus,
                    $nextStatus
                ),
                'metadata' => [
                    'error_report_id' => $errorReport->id,
                    'reference_code' => $errorReport->reference_code,
                    'http_status' => $errorReport->http_status,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "Error report {$errorReport->reference_code} updated to {$errorReport->statusLabel()}.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'report' => $errorReport->fresh(['user', 'resolver']),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function destroy(Request $request, ErrorReport $errorReport): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $referenceCode = $errorReport->reference_code;

        DB::transaction(function () use ($request, $actor, $errorReport, $referenceCode): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'error_report_deleted',
                'from_status' => $errorReport->status,
                'to_status' => null,
                'description' => sprintf('Deleted crash report %s (HTTP %d).', $referenceCode, $errorReport->http_status),
                'metadata' => [
                    'error_report_id' => $errorReport->id,
                    'reference_code' => $referenceCode,
                    'http_status' => $errorReport->http_status,
                ],
                'ip_address' => $request->ip(),
            ]);

            $errorReport->delete();
        });

        $message = "Error report {$referenceCode} deleted.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('super_admin.error_reports.index')
            ->with('success', $message);
    }
}
