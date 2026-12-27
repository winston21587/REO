<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\ProtocolStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Secretariat\StoreMeetingAgendaRequest;
use App\Http\Requests\Secretariat\StoreMeetingRequest;
use App\Http\Requests\Secretariat\UpdateMeetingRequest;
use App\Models\Meeting;
use App\Models\MeetingAgendaItem;
use App\Models\MeetingAttendee;
use App\Models\Protocol;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MeetingController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Meeting::class);

        $statusFilter = (string) $request->query('status', 'all');
        if (! in_array($statusFilter, ['all', 'Scheduled', 'Completed', 'Cancelled'], true)) {
            $statusFilter = 'all';
        }

        $search = trim((string) $request->query('search', ''));

        $query = Meeting::query()
            ->with([
                'creator',
                'agendaItems.protocol.researcher.user',
                'attendees.user',
            ]);

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('venue', 'like', $like);
            });
        }

        $meetings = $query
            ->orderByDesc('meeting_date')
            ->paginate(15)
            ->withQueryString();

        $eligibleProtocols = Protocol::query()
            ->whereIn('status', [
                ProtocolStatus::AwaitingClassification->value,
                ProtocolStatus::NeedsReviewer->value,
                ProtocolStatus::UnderReview->value,
                ProtocolStatus::RevisionSubmitted->value,
                ProtocolStatus::ReviewingRevisions->value,
                ProtocolStatus::ReadyForChairDecision->value,
            ])
            ->with('researcher.user')
            ->latest('updated_at')
            ->limit(100)
            ->get();

        $committeeUsers = User::query()
            ->whereIn('role', [UserRole::Chair->value, UserRole::Reviewer->value, UserRole::Admin->value])
            ->where('is_active', true)
            ->orderBy('role')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('secretariat.meetings', [
            'meetings' => $meetings,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'eligibleProtocols' => $eligibleProtocols,
            'committeeUsers' => $committeeUsers,
        ]);
    }

    public function store(StoreMeetingRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Meeting::class);

        $validated = $request->validated();

        $meeting = DB::transaction(function () use ($validated, $request): Meeting {
            $meeting = Meeting::create([
                'title' => trim((string) $validated['title']),
                'type' => (string) $validated['type'],
                'meeting_date' => $validated['meeting_date'],
                'venue' => isset($validated['venue']) ? trim((string) $validated['venue']) : null,
                'status' => (string) ($validated['status'] ?? 'Scheduled'),
                'agenda_status' => (string) ($validated['agenda_status'] ?? 'Draft'),
                'minutes' => $validated['minutes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $attendeeIds = collect((array) ($validated['attendee_ids'] ?? []))
                ->map(static fn ($id) => (int) $id)
                ->unique();

            if (! empty($validated['invite_all_committee'])) {
                $committeeIds = User::query()
                    ->whereIn('role', [UserRole::Chair->value, UserRole::Reviewer->value])
                    ->where('is_active', true)
                    ->pluck('id');
                $attendeeIds = $attendeeIds->merge($committeeIds)->unique();
            }

            if ($attendeeIds->isNotEmpty()) {
                $invitees = User::whereIn('id', $attendeeIds->all())
                    ->where('is_active', true)
                    ->get();

                foreach ($invitees as $invitee) {
                    MeetingAttendee::create([
                        'meeting_id' => $meeting->id,
                        'user_id' => $invitee->id,
                        'role' => $this->resolveAttendeeRole($invitee),
                        'status' => 'Invited',
                    ]);

                    $this->notifyMeetingInvitee($meeting, $invitee, 'invited');
                }
            }

            return $meeting->load(['agendaItems', 'attendees.user']);
        });

        $message = "Committee meeting \"{$meeting->title}\" scheduled and invitees notified.";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'meeting' => $meeting], 201);
        }

        return back()->with('success', $message);
    }

    public function update(UpdateMeetingRequest $request, Meeting $meeting): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $meeting);

        $validated = $request->validated();

        $updated = DB::transaction(function () use ($meeting, $validated): Meeting {
            $previousStatus = $meeting->status;
            $previousAgendaStatus = $meeting->agenda_status;

            $meeting->fill(collect($validated)->only([
                'title',
                'type',
                'meeting_date',
                'venue',
                'status',
                'agenda_status',
                'minutes',
            ])->all());
            $meeting->save();

            if (array_key_exists('attendee_ids', $validated)) {
                $desiredIds = collect((array) ($validated['attendee_ids'] ?? []))
                    ->map(static fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $existingIds = $meeting->attendees()->pluck('user_id')->map(static fn ($id) => (int) $id)->all();
                $toRemove = array_diff($existingIds, $desiredIds);
                $toAdd = array_diff($desiredIds, $existingIds);

                if (! empty($toRemove)) {
                    $meeting->attendees()->whereIn('user_id', $toRemove)->delete();
                }

                if (! empty($toAdd)) {
                    $newInvitees = User::whereIn('id', $toAdd)->where('is_active', true)->get();
                    foreach ($newInvitees as $invitee) {
                        MeetingAttendee::create([
                            'meeting_id' => $meeting->id,
                            'user_id' => $invitee->id,
                            'role' => $this->resolveAttendeeRole($invitee),
                            'status' => 'Invited',
                        ]);
                        $this->notifyMeetingInvitee($meeting, $invitee, 'invited');
                    }
                }
            }

            // Notify attendees when agenda becomes Final or meeting is Cancelled
            $becameFinal = $previousAgendaStatus !== 'Final' && $meeting->agenda_status === 'Final';
            $becameCancelled = $previousStatus !== 'Cancelled' && $meeting->status === 'Cancelled';

            if ($becameFinal || $becameCancelled) {
                $attendees = $meeting->attendees()->with('user')->get();
                foreach ($attendees as $attendee) {
                    if ($attendee->user && $attendee->user->is_active) {
                        $this->notifyMeetingInvitee(
                            $meeting,
                            $attendee->user,
                            $becameCancelled ? 'cancelled' : 'agenda_finalized'
                        );
                    }
                }
            }

            return $meeting->fresh(['agendaItems.protocol', 'attendees.user']);
        });

        $message = "Meeting \"{$updated->title}\" updated.";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'meeting' => $updated]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, Meeting $meeting): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $meeting);

        $title = $meeting->title;
        DB::transaction(static function () use ($meeting): void {
            $meeting->delete();
        });

        $message = "Meeting \"{$title}\" removed.";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function storeAgenda(StoreMeetingAgendaRequest $request, Meeting $meeting): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageAgenda', $meeting);

        $validated = $request->validated();

        $item = DB::transaction(static function () use ($meeting, $validated): MeetingAgendaItem {
            $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : ((int) $meeting->agendaItems()->max('sort_order') + 1);

            return MeetingAgendaItem::create([
                'meeting_id' => $meeting->id,
                'protocol_id' => $validated['protocol_id'] ?? null,
                'section' => trim((string) $validated['section']),
                'content' => trim((string) $validated['content']),
                'sort_order' => $nextSort,
            ]);
        });

        $message = 'Agenda item added to meeting.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'item' => $item->load('protocol')], 201);
        }

        return back()->with('success', $message);
    }

    public function destroyAgenda(Request $request, Meeting $meeting, MeetingAgendaItem $item): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageAgenda', $meeting);

        abort_unless($item->meeting_id === $meeting->id, 404);

        $item->delete();

        $message = 'Agenda item removed.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    private function resolveAttendeeRole(User $user): string
    {
        return match ($user->role) {
            UserRole::Chair => 'chair',
            UserRole::Admin => 'secretariat',
            default => 'reviewer',
        };
    }

    private function notifyMeetingInvitee(Meeting $meeting, User $user, string $event): void
    {
        $actionUrl = match ($user->role) {
            UserRole::Chair => '/chair/meetings',
            UserRole::Reviewer => '/reviewer/meetings',
            default => '/secretariat/meetings',
        };

        $dateText = $meeting->meeting_date?->format('F j, Y g:i A') ?? 'TBD';
        $venueText = $meeting->venue ?: 'WMSU REO Conference Room';

        [$title, $message, $type] = match ($event) {
            'cancelled' => [
                "Committee Meeting Cancelled: {$meeting->title}",
                "The {$meeting->type} REO meeting \"{$meeting->title}\" originally scheduled on {$dateText} has been cancelled.",
                'warning',
            ],
            'agenda_finalized' => [
                "Final Meeting Agenda Ready: {$meeting->title}",
                "The final agenda for \"{$meeting->title}\" ({$dateText} at {$venueText}) is now available for review.",
                'info',
            ],
            default => [
                "Committee Meeting Invitation: {$meeting->title}",
                "You have been invited to the {$meeting->type} REO meeting \"{$meeting->title}\" scheduled for {$dateText} at {$venueText}.",
                'info',
            ],
        };

        $this->notifications->notifyUser(
            user: $user,
            title: $title,
            message: $message,
            type: $type,
            actionUrl: $actionUrl,
            emailCategory: 'meeting_invites',
        );
    }
}
