<?php

namespace App\Http\Controllers\Reviewer;

use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviewer\RsvpMeetingRequest;
use App\Models\Meeting;
use App\Models\ProtocolReviewerAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->loadMissing('reviewer');
        $showResearcherIdentity = (bool) ($user->reviewer?->show_researcher_identity === true);

        $activeTab = (string) $request->query('tab', 'active');
        if (! in_array($activeTab, ['active', 'completed', 'all'], true)) {
            $activeTab = 'active';
        }

        $search = trim((string) $request->query('search', ''));
        $reviewableStatuses = [
            ProtocolStatus::UnderReview->value,
            ProtocolStatus::ReviewingRevisions->value,
        ];

        $baseScope = ProtocolReviewerAssignment::query()->where('reviewer_id', $user->id);

        $tabCounts = [
            'active' => (clone $baseScope)
                ->where('status', '!=', 'completed')
                ->whereHas('protocol', static fn ($pq) => $pq->whereIn('status', $reviewableStatuses))
                ->count(),
            'completed' => (clone $baseScope)
                ->where('status', 'completed')
                ->count(),
            'all' => (clone $baseScope)->count(),
        ];

        // Strictly avoid loading researcher PII when Blind Evaluation is enabled
        $eagerRelations = ['protocol.latestRevision'];
        if ($showResearcherIdentity) {
            $eagerRelations[] = 'protocol.researcher.user';
            $eagerRelations[] = 'protocol.researcher.college';
        }

        $query = (clone $baseScope)->with($eagerRelations);

        if ($activeTab === 'active') {
            $query->where('status', '!=', 'completed')
                ->whereHas('protocol', static fn ($pq) => $pq->whereIn('status', $reviewableStatuses));
        } elseif ($activeTab === 'completed') {
            $query->where('status', 'completed');
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->whereHas('protocol', function ($pq) use ($like, $showResearcherIdentity): void {
                $pq->where('protocol_code', 'like', $like)
                    ->orWhere('reoc_code', 'like', $like)
                    ->orWhere('study_title', 'like', $like);

                // Prevent Blind Evaluation side-channel search by researcher name
                if ($showResearcherIdentity) {
                    $pq->orWhereHas('researcher.user', static function ($uq) use ($like): void {
                        $uq->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like);
                    });
                }
            });
        }

        $assignments = $query
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('reviewer.dashboard', [
            'assignments' => $assignments,
            'activeTab' => $activeTab,
            'tabCounts' => $tabCounts,
            'search' => $search,
            'isBlind' => ! $showResearcherIdentity,
            'showResearcherIdentity' => $showResearcherIdentity,
            'reviewerProfile' => $user->reviewer,
        ]);
    }

    public function meetings(Request $request): View
    {
        Gate::authorize('viewAny', Meeting::class);

        $user = $request->user()->loadMissing('reviewer');
        $showResearcherIdentity = (bool) ($user->reviewer?->show_researcher_identity === true);

        $eager = [
            'creator',
            'agendaItems.protocol',
            'attendees.user',
        ];
        if ($showResearcherIdentity) {
            $eager[] = 'agendaItems.protocol.researcher.user';
        }

        $meetings = Meeting::query()
            ->where(static function ($q) use ($user): void {
                $q->whereHas('attendees', static fn ($aq) => $aq->where('user_id', $user->id))
                    ->orWhere('agenda_status', 'Final');
            })
            ->with($eager)
            ->orderByDesc('meeting_date')
            ->paginate(15)
            ->withQueryString();

        return view('reviewer.meetings', [
            'meetings' => $meetings,
            'currentUserId' => $user->id,
            'isBlind' => ! $showResearcherIdentity,
        ]);
    }

    public function rsvpMeeting(RsvpMeetingRequest $request, Meeting $meeting): JsonResponse|RedirectResponse
    {
        Gate::authorize('rsvp', $meeting);

        $attendee = $meeting->attendees()
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $attendee->forceFill([
            'status' => (string) $request->validated('status'),
            'remarks' => $request->validated('remarks'),
        ])->save();

        $message = "RSVP updated to {$attendee->status} for \"{$meeting->title}\".";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'status' => $attendee->status]);
        }

        return back()->with('success', $message);
    }
}
