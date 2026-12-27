<x-layouts.app title="Board Meetings & Agendas" subtitle="Review scheduled REO full board deliberations, protocol agenda lineups, and confirm attendance">
    <x-slot:actions>
        <a href="{{ route('chair.desk') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
            <span class="hidden sm:inline">Signatory Desk</span>
            <span class="sm:hidden">Desk</span>
        </a>
    </x-slot:actions>

    <div class="space-y-4">
        @if ($meetings->isEmpty())
            <div class="reo-card p-8">
                <x-ui.empty-state
                    title="No committee meetings scheduled"
                    description="Upcoming and historical REO board meetings convened by the Secretariat will appear here."
                />
            </div>
        @else
            @foreach ($meetings as $meeting)
                @php
                    $myAttendee = $meeting->attendees->firstWhere('user_id', $currentUserId);
                    $confirmedCount = $meeting->attendees->where('status', 'Confirmed')->count();
                    $statusClass = match ($meeting->status) {
                        'Completed' => 'reo-status-approved',
                        'Cancelled' => 'reo-status-action',
                        default => 'reo-status-assigned',
                    };
                @endphp
                <article x-data="{ expanded: {{ $loop->first ? 'true' : 'false' }}, showRsvpNote: false }" class="reo-card overflow-hidden">
                    <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div class="min-w-0 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="reo-status {{ $statusClass }}">{{ $meeting->status }}</span>
                                <span class="reo-code">{{ $meeting->type }} Board</span>
                                <span class="text-xs font-semibold text-ink-muted">Agenda: {{ $meeting->agenda_status }}</span>
                                @if ($myAttendee)
                                    <span class="reo-status {{ $myAttendee->status === 'Confirmed' ? 'reo-status-approved' : ($myAttendee->status === 'Regrets' ? 'reo-status-action' : 'reo-status-triage') }}">
                                        Your RSVP: {{ $myAttendee->status }}
                                    </span>
                                @endif
                            </div>

                            <h3 class="font-heading text-base font-bold text-ink leading-snug">
                                {{ $meeting->title }}
                            </h3>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
                                <span class="font-medium text-ink-secondary reo-tabular">
                                    {{ $meeting->meeting_date?->format('M d, Y h:i A') ?? 'Date TBD' }}
                                </span>
                                @if ($meeting->venue)
                                    <span>Venue / Link: {{ $meeting->venue }}</span>
                                @endif
                                <span class="reo-tabular">
                                    Agenda Items: <strong>{{ $meeting->agendaItems->count() }}</strong>
                                </span>
                                <span class="reo-tabular">
                                    Confirmed Quorum: <strong>{{ $confirmedCount }} / {{ $meeting->attendees->count() }}</strong>
                                </span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            @if ($myAttendee && $meeting->status === 'Scheduled')
                                <form method="POST" action="{{ route('chair.meetings.rsvp', $meeting) }}" class="inline-flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="status" value="Confirmed">
                                    <button
                                        type="submit"
                                        class="reo-btn {{ $myAttendee->status === 'Confirmed' ? 'reo-btn-success' : 'reo-btn-secondary' }} reo-btn-sm"
                                    >
                                        Confirm Attendance
                                    </button>
                                </form>

                                <button
                                    type="button"
                                    @click="showRsvpNote = !showRsvpNote"
                                    class="reo-btn {{ $myAttendee->status === 'Regrets' ? 'reo-btn-danger' : 'reo-btn-secondary' }} reo-btn-sm"
                                >
                                    Send Regrets
                                </button>
                            @endif

                            <button type="button" @click="expanded = !expanded" class="reo-btn reo-btn-secondary reo-btn-sm">
                                <span x-text="expanded ? 'Hide Agenda' : 'View Agenda'"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Optional Regrets Remarks Form --}}
                    @if ($myAttendee && $meeting->status === 'Scheduled')
                        <div
                            x-show="showRsvpNote"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-120"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            class="px-4 sm:px-5 py-3.5 border-t border-hairline-subtle bg-crimson-50/75"
                        >
                            <form method="POST" action="{{ route('chair.meetings.rsvp', $meeting) }}" class="flex flex-col sm:flex-row sm:items-end gap-3">
                                @csrf
                                <input type="hidden" name="status" value="Regrets">
                                <div class="flex-1 min-w-0">
                                    <label for="chair-rsvp-remarks-{{ $meeting->id }}" class="reo-label">Regrets Note / Proxy Instruction (Optional)</label>
                                    <input
                                        id="chair-rsvp-remarks-{{ $meeting->id }}"
                                        type="text"
                                        name="remarks"
                                        value="{{ $myAttendee->remarks }}"
                                        placeholder="State conflict or designate acting Chair for quorum record..."
                                        class="reo-input"
                                    >
                                </div>
                                <button type="submit" class="reo-btn reo-btn-danger reo-btn-sm w-full sm:w-auto">Submit Regrets</button>
                            </form>
                        </div>
                    @endif

                    {{-- Expandable Read-Only Agenda & Attendance Roster --}}
                    <div
                        x-show="expanded"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 -translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-120"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="border-t border-hairline-subtle bg-surface-muted/60 p-4 sm:p-5 grid grid-cols-1 lg:grid-cols-12 gap-5"
                    >
                        <div class="lg:col-span-8 space-y-3 min-w-0">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">
                                Deliberation Agenda ({{ $meeting->agendaItems->count() }})
                            </h4>
                            @if ($meeting->agendaItems->isEmpty())
                                <p class="text-xs text-ink-muted">No agenda items published by Secretariat yet.</p>
                            @else
                                <div class="bg-surface-card rounded-lg divide-y divide-hairline-subtle">
                                    @foreach ($meeting->agendaItems as $item)
                                        <div class="p-3.5 text-xs space-y-1.5">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <span class="font-bold uppercase tracking-wider text-crimson">{{ $item->section }}</span>
                                                @if ($item->protocol)
                                                    <a href="{{ route('chair.protocols.show', $item->protocol) }}" class="reo-code hover:border-crimson transition-colors duration-150">
                                                        Open {{ $item->protocol->display_code }}
                                                    </a>
                                                @endif
                                            </div>
                                            <p class="text-ink-secondary whitespace-pre-line">{{ $item->content }}</p>
                                            @if ($item->protocol)
                                                <p class="text-ink-muted break-words">
                                                    Protocol: <strong class="text-ink">{{ $item->protocol->study_title }}</strong>
                                                    ({{ $item->protocol->researcher?->user?->full_name ?? 'Researcher' }})
                                                </p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            @if ($meeting->minutes)
                                <div class="bg-surface-card rounded-lg p-3.5 text-xs space-y-1">
                                    <span class="font-bold uppercase tracking-wider text-ink-muted">Official Minutes</span>
                                    <p class="text-ink-secondary whitespace-pre-line">{{ $meeting->minutes }}</p>
                                </div>
                            @endif
                        </div>

                        <div class="lg:col-span-4 space-y-3 min-w-0">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">
                                Committee Attendance ({{ $meeting->attendees->count() }})
                            </h4>
                            @if ($meeting->attendees->isEmpty())
                                <p class="text-xs text-ink-muted">No attendees listed.</p>
                            @else
                                <div class="bg-surface-card rounded-lg divide-y divide-hairline-subtle max-h-64 overflow-y-auto">
                                    @foreach ($meeting->attendees as $att)
                                        <div class="px-3 py-2.5 flex items-center justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <p class="font-semibold text-ink break-words sm:truncate">{{ $att->user?->full_name ?? 'Member' }}</p>
                                                <p class="text-ink-muted capitalize">{{ $att->role }}</p>
                                            </div>
                                            <span class="reo-status {{ $att->status === 'Confirmed' ? 'reo-status-approved' : ($att->status === 'Regrets' ? 'reo-status-action' : 'reo-status-triage') }} shrink-0">
                                                {{ $att->status }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach

            @if ($meetings->hasPages())
                <div class="reo-card px-4 py-3">
                    {{ $meetings->links() }}
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
