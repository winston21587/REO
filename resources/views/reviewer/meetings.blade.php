@php
    $rsvpTone = static function (?string $status): string {
        return match ($status) {
            'Confirmed' => 'reo-status-approved',
            'Regrets' => 'reo-status-action',
            default => 'reo-status-triage',
        };
    };

    $meetingStatusTone = static function (?string $status): string {
        return match (strtolower((string) $status)) {
            'completed' => 'reo-status-approved',
            'cancelled' => 'reo-status-action',
            'in progress', 'ongoing' => 'reo-status-review',
            default => 'reo-status-assigned',
        };
    };
@endphp

<x-layouts.app
    title="Board Meetings & Agendas"
    subtitle="Review scheduled ethics committee meetings, protocol deliberation agendas, and RSVP attendance."
>
    <x-slot:actions>
        <a href="{{ route('reviewer.dashboard') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span class="hidden sm:inline">Reviewer Queue</span>
            <span class="sm:hidden">Queue</span>
        </a>
    </x-slot:actions>

    <div class="space-y-5">
        @if($isBlind)
            <div role="status" class="rounded-xl bg-crimson-50/80 p-4">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 shrink-0 text-crimson">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-ink">Blind Agenda Mode (SOP 4.3)</h2>
                        <p class="mt-0.5 text-sm text-ink-secondary">
                            Principal investigator names are masked on all meeting agenda entries to maintain double-blind protocol evaluation standards.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        @if($meetings->isEmpty())
            <div class="reo-card p-8">
                <x-ui.empty-state
                    title="No committee meetings scheduled"
                    description="Upcoming full board sessions and finalized agendas assigned to you will be listed here."
                />
            </div>
        @else
            <div class="space-y-4">
                @foreach($meetings as $meeting)
                    @php
                        $myAttendance = $meeting->attendees->firstWhere('user_id', $currentUserId);
                        $confirmedCount = $meeting->attendees->where('status', 'Confirmed')->count();
                        $totalAttendees = $meeting->attendees->count();
                    @endphp
                    <article
                        x-data="{ agendaOpen: {{ $loop->first ? 'true' : 'false' }}, minutesOpen: false, rsvpNotesOpen: false }"
                        class="reo-card overflow-hidden"
                    >
                        <div class="p-4 sm:p-5">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="min-w-0 flex-1 space-y-2">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span class="reo-status {{ $meetingStatusTone($meeting->status) }}">
                                            {{ $meeting->status ?: 'Scheduled' }}
                                        </span>
                                        <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                        <span class="reo-status {{ $meeting->agenda_status === 'Final' ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            Agenda: {{ $meeting->agenda_status ?: 'Draft' }}
                                        </span>
                                        @if($meeting->type)
                                            <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                            <span class="text-xs font-semibold uppercase tracking-wider text-ink-muted">{{ $meeting->type }}</span>
                                        @endif
                                    </div>

                                    <h3 class="text-lg font-bold text-ink leading-snug break-words">{{ $meeting->title }}</h3>

                                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-ink-secondary">
                                        <span class="reo-tabular inline-flex items-center gap-1.5">
                                            <svg class="h-4 w-4 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                                            </svg>
                                            <span>{{ $meeting->meeting_date?->format('M d, Y g:i A') ?? 'Date TBD' }}</span>
                                        </span>

                                        @if($meeting->venue)
                                            <span class="inline-flex items-center gap-1.5 break-words">
                                                <svg class="h-4 w-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                                </svg>
                                                <span>{{ $meeting->venue }}</span>
                                            </span>
                                        @endif

                                        <span class="reo-tabular text-xs text-ink-muted">
                                            {{ $meeting->agendaItems->count() }} agenda item(s) &middot; {{ $confirmedCount }}/{{ $totalAttendees }} confirmed
                                        </span>
                                    </div>
                                </div>

                                {{-- RSVP Attendance Block (Tonal Panel, Zero border-l) --}}
                                @if($myAttendance)
                                    <div class="shrink-0 space-y-2.5 rounded-xl bg-surface-muted/70 p-3.5 lg:w-72">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-bold uppercase tracking-wider text-ink-muted">My RSVP</span>
                                            <span class="reo-status {{ $rsvpTone($myAttendance->status) }}">
                                                {{ $myAttendance->status ?: 'Pending' }}
                                            </span>
                                        </div>

                                        <form method="POST" action="{{ route('reviewer.meetings.rsvp', $meeting) }}" class="space-y-2">
                                            @csrf
                                            <div class="grid grid-cols-2 gap-2">
                                                <button
                                                    type="submit"
                                                    name="status"
                                                    value="Confirmed"
                                                    class="reo-btn reo-btn-sm {{ $myAttendance->status === 'Confirmed' ? 'reo-btn-success' : 'reo-btn-secondary' }}"
                                                >
                                                    Confirm
                                                </button>
                                                <button
                                                    type="submit"
                                                    name="status"
                                                    value="Regrets"
                                                    class="reo-btn reo-btn-sm {{ $myAttendance->status === 'Regrets' ? 'reo-btn-danger' : 'reo-btn-secondary' }}"
                                                >
                                                    Send Regrets
                                                </button>
                                            </div>
                                            <div>
                                                <label for="rsvp-remarks-{{ $meeting->id }}" class="sr-only">Optional RSVP note</label>
                                                <input
                                                    id="rsvp-remarks-{{ $meeting->id }}"
                                                    type="text"
                                                    name="remarks"
                                                    value="{{ old('remarks', $myAttendance->remarks) }}"
                                                    maxlength="1000"
                                                    placeholder="Optional attendance note..."
                                                    class="reo-input"
                                                >
                                            </div>
                                        </form>
                                    </div>
                                @endif
                            </div>

                            {{-- Expandable Section Toggles --}}
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-hairline-subtle pt-3">
                                <button
                                    type="button"
                                    @click="agendaOpen = !agendaOpen"
                                    :aria-expanded="agendaOpen"
                                    class="reo-btn reo-btn-secondary reo-btn-sm"
                                >
                                    <span x-text="agendaOpen ? 'Hide Agenda' : 'View Agenda ({{ $meeting->agendaItems->count() }})'"></span>
                                </button>

                                @if($meeting->minutes)
                                    <button
                                        type="button"
                                        @click="minutesOpen = !minutesOpen"
                                        :aria-expanded="minutesOpen"
                                        class="reo-btn reo-btn-ghost reo-btn-sm"
                                    >
                                        <span x-text="minutesOpen ? 'Hide Minutes' : 'View Minutes'"></span>
                                    </button>
                                @endif
                            </div>
                        </div>

                        {{-- Agenda Items Drawer/Accordion --}}
                        <div
                            x-show="agendaOpen"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-120"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            class="border-t border-hairline-subtle bg-surface-50 px-4 py-3.5 sm:px-5"
                        >
                            <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">Deliberation Agenda</h4>
                            @if($meeting->agendaItems->isEmpty())
                                <p class="mt-2 text-sm text-ink-muted">No agenda items have been added to this meeting yet.</p>
                            @else
                                <ol class="mt-2.5 divide-y divide-hairline-subtle">
                                    @foreach($meeting->agendaItems as $idx => $item)
                                        <li class="py-2.5 first:pt-0 last:pb-0">
                                            <div class="flex flex-col gap-1.5 sm:flex-row sm:items-start sm:justify-between">
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="reo-tabular text-xs font-bold text-ink-muted">{{ $idx + 1 }}.</span>
                                                        @if($item->section)
                                                            <span class="text-xs font-bold uppercase tracking-wider text-crimson">{{ $item->section }}</span>
                                                        @endif
                                                        @if($item->protocol)
                                                            <span class="reo-code">{{ $item->protocol->display_code }}</span>
                                                        @endif
                                                    </div>
                                                    @if($item->protocol)
                                                        <p class="mt-1 text-sm font-semibold text-ink leading-snug break-words">{{ $item->protocol->study_title }}</p>
                                                        <p class="mt-0.5 text-xs text-ink-muted">
                                                            @if($isBlind)
                                                                Researcher Identity Masked (SOP 4.3)
                                                            @else
                                                                Investigator: {{ $item->protocol->researcher?->user?->full_name ?? 'Unavailable' }}
                                                            @endif
                                                        </p>
                                                    @endif
                                                    @if($item->content)
                                                        <p class="mt-1 text-sm text-ink-secondary">{{ $item->content }}</p>
                                                    @endif
                                                </div>
                                                @if($item->protocol)
                                                    <div class="shrink-0">
                                                        <x-ui.status-badge :status="$item->protocol->status" />
                                                    </div>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>

                        {{-- Minutes Accordion --}}
                        @if($meeting->minutes)
                            <div
                                x-show="minutesOpen"
                                x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-120"
                                x-transition:leave-start="opacity-100"
                                x-transition:leave-end="opacity-0"
                                class="border-t border-hairline-subtle bg-surface-card px-4 py-4 sm:px-5"
                            >
                                <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">Recorded Meeting Minutes</h4>
                                <div class="mt-2 whitespace-pre-line text-sm leading-relaxed text-ink-secondary">{{ $meeting->minutes }}</div>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            @if($meetings->hasPages())
                <div class="reo-card px-4 py-3">
                    {{ $meetings->links() }}
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
