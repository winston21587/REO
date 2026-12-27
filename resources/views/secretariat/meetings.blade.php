@php
    $meetingsMap = [];
    foreach ($meetings->items() as $meeting) {
        $meetingsMap[$meeting->id] = [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'type' => $meeting->type,
            'meeting_date' => $meeting->meeting_date?->format('Y-m-d\TH:i') ?? '',
            'venue' => $meeting->venue ?? '',
            'status' => $meeting->status,
            'agenda_status' => $meeting->agenda_status,
            'minutes' => $meeting->minutes ?? '',
            'attendee_ids' => $meeting->attendees->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
            'update_url' => route('secretariat.meetings.update', $meeting),
        ];
    }
@endphp

<x-layouts.app title="Committee Meetings & Agenda" subtitle="Schedule REO board deliberations, assign protocol agenda items, and track member RSVPs">
    <x-slot:actions>
        <button
            type="button"
            @click="window.dispatchEvent(new CustomEvent('reo-open-meeting-drawer', { detail: { mode: 'create' } }))"
            class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150"
            aria-label="Schedule Meeting"
            title="Schedule Meeting"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Schedule Meeting</span>
        </button>
    </x-slot:actions>

    <script>
        window.reoSecretariatMeetings = function (config) {
            return {
                meetingsMap: config.meetingsMap || {},
                storeUrl: config.storeUrl,
                drawerOpen: false,
                mode: 'create',
                formAction: config.storeUrl,
                form: {
                    title: '',
                    type: 'Regular',
                    meeting_date: '',
                    venue: '',
                    status: 'Scheduled',
                    agenda_status: 'Draft',
                    minutes: '',
                    invite_all_committee: false,
                    attendee_ids: [],
                },

                init() {
                    window.addEventListener('reo-open-meeting-drawer', (e) => {
                        const detail = e.detail || {};
                        if (detail.mode === 'edit' && detail.id) {
                            this.openEdit(detail.id);
                        } else {
                            this.openCreate();
                        }
                    });
                },

                openCreate() {
                    this.mode = 'create';
                    this.formAction = this.storeUrl;
                    this.form = {
                        title: '',
                        type: 'Regular',
                        meeting_date: '',
                        venue: 'WMSU REO Conference Room',
                        status: 'Scheduled',
                        agenda_status: 'Draft',
                        minutes: '',
                        invite_all_committee: true,
                        attendee_ids: [],
                    };
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                openEdit(meetingId) {
                    const item = this.meetingsMap[String(meetingId)];
                    if (!item) return;
                    this.mode = 'edit';
                    this.formAction = item.update_url;
                    this.form = {
                        title: item.title || '',
                        type: item.type || 'Regular',
                        meeting_date: item.meeting_date || '',
                        venue: item.venue || '',
                        status: item.status || 'Scheduled',
                        agenda_status: item.agenda_status || 'Draft',
                        minutes: item.minutes || '',
                        invite_all_committee: false,
                        attendee_ids: Array.isArray(item.attendee_ids) ? [...item.attendee_ids] : [],
                    };
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                closeDrawer() {
                    this.drawerOpen = false;
                    document.documentElement.classList.remove('overflow-hidden');
                },
            };
        };
    </script>

    <div
        x-data="reoSecretariatMeetings({
            meetingsMap: @js($meetingsMap),
            storeUrl: @js(route('secretariat.meetings.store')),
        })"
        @keydown.escape.window="if (drawerOpen) closeDrawer()"
        class="space-y-5"
    >
        {{-- Status Tabs & Search --}}
        <div class="reo-card">
            <div class="reo-tabs px-4 overflow-x-auto no-scrollbar whitespace-nowrap" role="tablist" aria-label="Meeting status filter">
                @foreach (['all' => 'All Meetings', 'Scheduled' => 'Scheduled', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $stKey => $stLabel)
                    <a
                        href="{{ route('secretariat.meetings.index', array_filter(['status' => $stKey === 'all' ? null : $stKey, 'search' => $search])) }}"
                        role="tab"
                        aria-selected="{{ $statusFilter === $stKey ? 'true' : 'false' }}"
                        class="reo-tab transition-colors duration-150 {{ $statusFilter === $stKey ? 'reo-tab-active' : '' }}"
                    >
                        {{ $stLabel }}
                    </a>
                @endforeach
            </div>

            <div class="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <form method="GET" action="{{ route('secretariat.meetings.index') }}" class="flex flex-1 flex-col sm:flex-row items-stretch sm:items-center gap-2.5 max-w-xl">
                    @if ($statusFilter !== 'all')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    <div class="relative flex-1 min-w-0">
                        <label for="meetings-search" class="sr-only">Search meetings</label>
                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            id="meetings-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search meeting title or venue..."
                            class="reo-input pl-9"
                        >
                    </div>
                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150">Filter</button>
                    @if ($search !== '')
                        <a href="{{ route('secretariat.meetings.index', array_filter(['status' => $statusFilter === 'all' ? null : $statusFilter])) }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">Reset</a>
                    @endif
                </form>

                <p class="text-xs text-ink-muted reo-tabular shrink-0">
                    {{ number_format($meetings->total()) }} meetings recorded
                </p>
            </div>
        </div>

        {{-- Meetings Ledger with Expandable Agenda & RSVP Manager --}}
        @if ($meetings->isEmpty())
            <div class="reo-card p-8">
                <x-ui.empty-state
                    title="No committee meetings scheduled"
                    description="Create a Regular or Special REO meeting to invite board members and assemble protocol review agendas."
                >
                    <button type="button" @click="openCreate()" class="reo-btn reo-btn-primary reo-btn-sm transition-colors duration-150">
                        Schedule First Meeting
                    </button>
                </x-ui.empty-state>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($meetings as $meeting)
                    @php
                        $confirmedCount = $meeting->attendees->where('status', 'Confirmed')->count();
                        $regretsCount = $meeting->attendees->where('status', 'Regrets')->count();
                        $invitedCount = $meeting->attendees->where('status', 'Invited')->count();
                        $statusClass = match ($meeting->status) {
                            'Completed' => 'reo-status-approved',
                            'Cancelled' => 'reo-status-action',
                            default => 'reo-status-assigned',
                        };
                    @endphp
                    <article x-data="{ expanded: {{ $loop->first ? 'true' : 'false' }} }" class="reo-card overflow-hidden">
                        <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <span class="reo-status {{ $statusClass }}">{{ $meeting->status }}</span>
                                    <span class="reo-code">{{ $meeting->type }} Board</span>
                                    <span class="text-xs font-semibold text-ink-muted">
                                        Agenda: {{ $meeting->agenda_status }}
                                    </span>
                                </div>
                                <h3 class="font-heading text-base font-bold text-ink leading-snug break-words">
                                    {{ $meeting->title }}
                                </h3>
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
                                    <span class="reo-tabular font-medium text-ink-secondary">
                                        {{ $meeting->meeting_date?->format('M d, Y h:i A') ?? 'Date TBD' }}
                                    </span>
                                    @if ($meeting->venue)
                                        <span class="break-words">Venue / Link: {{ $meeting->venue }}</span>
                                    @endif
                                    <span class="reo-tabular">
                                        Agenda Items: <strong>{{ $meeting->agendaItems->count() }}</strong>
                                    </span>
                                    <span class="reo-tabular">
                                        RSVPs: <strong class="text-status-approved">{{ $confirmedCount }} Confirmed</strong>,
                                        {{ $regretsCount }} Regrets,
                                        {{ $invitedCount }} Pending
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <button type="button" @click="expanded = !expanded" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">
                                    <span x-text="expanded ? 'Hide Agenda & RSVPs' : 'Manage Agenda & RSVPs'"></span>
                                </button>
                                <button type="button" @click="openEdit({{ $meeting->id }})" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">
                                    Edit
                                </button>
                                <form
                                    method="POST"
                                    action="{{ route('secretariat.meetings.destroy', $meeting) }}"
                                    @submit.prevent="window.reoConfirm({
                                        title: 'Remove Meeting',
                                        message: 'Delete {{ addslashes($meeting->title) }} along with its agenda items and attendee records?',
                                        confirmText: 'Delete Meeting',
                                        variant: 'danger'
                                    }).then(ok => { if (ok) $el.submit(); })"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm min-h-[44px] text-status-action transition-colors duration-150">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Expandable Agenda Items & Attendee RSVPs --}}
                        <div
                            x-show="expanded"
                            x-cloak
                            x-transition:enter="transition ease-out duration-180"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="border-t border-hairline-subtle bg-surface-muted/70"
                        >
                            <div class="p-4 sm:p-5 grid grid-cols-1 lg:grid-cols-12 gap-5">
                                {{-- Agenda Manager (7 cols) --}}
                                <div class="lg:col-span-7 space-y-4 min-w-0">
                                    <div class="flex items-center justify-between">
                                        <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">
                                            Meeting Agenda ({{ $meeting->agendaItems->count() }})
                                        </h4>
                                    </div>

                                    @if ($meeting->agendaItems->isNotEmpty())
                                        <div class="bg-surface-card rounded-xl divide-y divide-hairline-subtle overflow-hidden">
                                            @foreach ($meeting->agendaItems as $item)
                                                <div class="p-3.5 flex items-start justify-between gap-3 text-xs">
                                                    <div class="min-w-0 flex-1 space-y-1">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="font-bold text-crimson uppercase tracking-wider break-words">{{ $item->section }}</span>
                                                            @if ($item->protocol)
                                                                <a href="{{ route('secretariat.protocols.show', $item->protocol) }}" class="reo-code hover:border-crimson transition-colors duration-150">
                                                                    {{ $item->protocol->display_code }}
                                                                </a>
                                                            @endif
                                                        </div>
                                                        <p class="text-ink-secondary whitespace-pre-line break-words">{{ $item->content }}</p>
                                                    </div>
                                                    <form
                                                        method="POST"
                                                        action="{{ route('secretariat.meetings.agenda.destroy', [$meeting, $item]) }}"
                                                        @submit.prevent="window.reoConfirm({
                                                            title: 'Remove Agenda Item',
                                                            message: 'Remove this item from the meeting agenda?',
                                                            confirmText: 'Remove',
                                                            variant: 'danger'
                                                        }).then(ok => { if (ok) $el.submit(); })"
                                                        class="shrink-0"
                                                    >
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="inline-flex items-center min-h-[36px] px-2 rounded-md text-xs font-semibold text-status-action hover:bg-rose-50 transition-colors duration-150">Remove</button>
                                                    </form>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="text-xs text-ink-muted">No agenda items added yet.</p>
                                    @endif

                                    {{-- Add Agenda Item Inline Form --}}
                                    <form method="POST" action="{{ route('secretariat.meetings.agenda.store', $meeting) }}" class="bg-surface-card rounded-xl p-4 space-y-3">
                                        @csrf
                                        <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Add Agenda Item</p>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                            <div>
                                                <label for="agenda-section-{{ $meeting->id }}" class="reo-label">Section Heading</label>
                                                <input
                                                    id="agenda-section-{{ $meeting->id }}"
                                                    type="text"
                                                    name="section"
                                                    required
                                                    placeholder="e.g. Full Board Review, New Submissions"
                                                    class="reo-input"
                                                >
                                            </div>
                                            <div>
                                                <label for="agenda-protocol-{{ $meeting->id }}" class="reo-label">Link Protocol (Optional)</label>
                                                <select id="agenda-protocol-{{ $meeting->id }}" name="protocol_id" class="reo-select">
                                                    <option value="">General Committee Business</option>
                                                    @foreach ($eligibleProtocols as $ep)
                                                        <option value="{{ $ep->id }}">
                                                            {{ $ep->display_code }} : {{ \Illuminate\Support\Str::limit($ep->study_title, 55) }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div>
                                            <label for="agenda-content-{{ $meeting->id }}" class="reo-label">Discussion / Action Item</label>
                                            <textarea
                                                id="agenda-content-{{ $meeting->id }}"
                                                name="content"
                                                rows="2"
                                                required
                                                placeholder="Describe deliberation items, protocol presentation notes, or voting points..."
                                                class="reo-textarea min-h-[68px]"
                                            ></textarea>
                                        </div>
                                        <div class="flex justify-end">
                                            <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150">Add to Agenda</button>
                                        </div>
                                    </form>
                                </div>

                                {{-- Attendee RSVPs & Minutes (5 cols) --}}
                                <div class="lg:col-span-5 space-y-4 min-w-0">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-ink-muted">
                                        Invited Members &amp; RSVP Status ({{ $meeting->attendees->count() }})
                                    </h4>

                                    @if ($meeting->attendees->isEmpty())
                                        <p class="text-xs text-ink-muted">No attendees invited. Edit this meeting to invite committee members.</p>
                                    @else
                                        <div class="bg-surface-card rounded-xl divide-y divide-hairline-subtle max-h-72 overflow-y-auto overscroll-contain">
                                            @foreach ($meeting->attendees as $att)
                                                @php
                                                    $rsvpClass = match ($att->status) {
                                                        'Confirmed' => 'reo-status-approved',
                                                        'Regrets' => 'reo-status-action',
                                                        default => 'reo-status-triage',
                                                    };
                                                @endphp
                                                <div class="px-3.5 py-2.5 flex flex-wrap items-start justify-between gap-2 text-xs">
                                                    <div class="min-w-0 flex-1">
                                                        <p class="font-semibold text-ink break-words">{{ $att->user?->full_name ?? 'Member' }}</p>
                                                        <p class="text-ink-muted capitalize">{{ $att->role }}</p>
                                                        @if ($att->remarks)
                                                            <p class="text-ink-secondary italic mt-0.5 break-words">{{ $att->remarks }}</p>
                                                        @endif
                                                    </div>
                                                    <span class="reo-status {{ $rsvpClass }} shrink-0">{{ $att->status }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if ($meeting->minutes)
                                        <div class="bg-surface-card rounded-xl p-4 text-xs space-y-1.5">
                                            <span class="font-bold uppercase tracking-wider text-ink-muted">Minutes / Summary</span>
                                            <p class="text-ink-secondary whitespace-pre-line break-words">{{ $meeting->minutes }}</p>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach

                @if ($meetings->hasPages())
                    <div class="reo-card px-4 py-3">
                        {{ $meetings->links() }}
                    </div>
                @endif
            </div>
        @endif

        {{-- Create / Edit Meeting Slide-Over Drawer --}}
        <template x-teleport="body">
            <div
                x-show="drawerOpen"
                x-cloak
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50"
                role="dialog"
                aria-modal="true"
                aria-labelledby="meeting-drawer-title"
            >
                <div
                    x-show="drawerOpen"
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="reo-scrim"
                    @click="closeDrawer()"
                ></div>

                <aside
                    x-show="drawerOpen"
                    x-transition:enter="transition-transform ease-out duration-200"
                    x-transition:enter-start="translate-x-full"
                    x-transition:enter-end="translate-x-0"
                    x-transition:leave="transition-transform ease-in duration-150"
                    x-transition:leave-start="translate-x-0"
                    x-transition:leave-end="translate-x-full"
                    class="reo-drawer reo-drawer-wide w-full max-w-full sm:max-w-xl"
                >
                    <div class="px-4 sm:px-5 py-4 border-b border-hairline bg-surface-card text-ink flex items-center justify-between gap-3 shrink-0">
                        <div class="min-w-0">
                            <h2 id="meeting-drawer-title" class="font-heading text-base font-bold text-ink" x-text="mode === 'create' ? 'Schedule Committee Meeting' : 'Update Meeting Details'"></h2>
                            <p class="text-xs text-ink-muted mt-0.5">Invited members receive automatic portal and email notifications.</p>
                        </div>
                        <button type="button" @click="closeDrawer()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form method="POST" :action="formAction" class="flex-1 flex flex-col min-h-0">
                        @csrf
                        <template x-if="mode === 'edit'">
                            <input type="hidden" name="_method" value="PATCH">
                        </template>

                        <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 pb-8 space-y-4">
                            <div>
                                <label for="mtg-title" class="reo-label">Meeting Title</label>
                                <input id="mtg-title" type="text" name="title" x-model="form.title" required placeholder="e.g. Q4 Regular Full Board Ethics Deliberation" class="reo-input">
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label for="mtg-type" class="reo-label">Meeting Type</label>
                                    <select id="mtg-type" name="type" x-model="form.type" required class="reo-select">
                                        <option value="Regular">Regular Meeting</option>
                                        <option value="Special">Special Meeting</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="mtg-date" class="reo-label">Date &amp; Time</label>
                                    <input id="mtg-date" type="datetime-local" name="meeting_date" x-model="form.meeting_date" required class="reo-input reo-tabular">
                                </div>
                            </div>

                            <div>
                                <label for="mtg-venue" class="reo-label">Venue or Online Conference Link</label>
                                <input id="mtg-venue" type="text" name="venue" x-model="form.venue" placeholder="WMSU REO Conference Room or Zoom/Google Meet URL" class="reo-input">
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label for="mtg-status" class="reo-label">Meeting Status</label>
                                    <select id="mtg-status" name="status" x-model="form.status" class="reo-select">
                                        <option value="Scheduled">Scheduled</option>
                                        <option value="Completed">Completed</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="mtg-agenda-status" class="reo-label">Agenda Status</label>
                                    <select id="mtg-agenda-status" name="agenda_status" x-model="form.agenda_status" class="reo-select">
                                        <option value="Draft">Draft</option>
                                        <option value="Provisional">Provisional</option>
                                        <option value="Final">Final (Notifies Attendees)</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label for="mtg-minutes" class="reo-label">Minutes / Meeting Notes (Optional)</label>
                                <textarea id="mtg-minutes" name="minutes" rows="3" x-model="form.minutes" placeholder="Record attendance summary, quorum confirmation, or resolution notes..." class="reo-textarea"></textarea>
                            </div>

                            {{-- Committee Invitees --}}
                            <div class="pt-3 border-t border-hairline-subtle space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="reo-label mb-0">Committee Invitees</span>
                                    <label
                                        x-show="mode === 'create'"
                                        x-transition.opacity.duration.150ms
                                        class="inline-flex items-center gap-2 text-xs font-semibold text-ink cursor-pointer"
                                    >
                                        <input type="checkbox" name="invite_all_committee" value="1" x-model="form.invite_all_committee" class="rounded border-hairline-strong text-crimson focus:ring-crimson">
                                        <span>Invite All Chair &amp; Reviewers</span>
                                    </label>
                                </div>

                                <div class="max-h-56 overflow-y-auto overscroll-contain rounded-xl divide-y divide-hairline-subtle bg-surface-muted/75">
                                    @foreach ($committeeUsers as $member)
                                        <label class="flex items-center justify-between gap-2 min-h-[44px] px-3.5 py-2 text-xs hover:bg-surface-subtle/60 cursor-pointer transition-colors duration-150">
                                            <span class="flex items-center gap-2.5 min-w-0">
                                                <input
                                                    type="checkbox"
                                                    name="attendee_ids[]"
                                                    value="{{ $member->id }}"
                                                    x-model.number="form.attendee_ids"
                                                    class="rounded border-hairline-strong text-crimson focus:ring-crimson"
                                                >
                                                <span class="font-medium text-ink break-words">{{ $member->full_name }}</span>
                                            </span>
                                            <span class="reo-status reo-status-neutral shrink-0">{{ $member->role->label() }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-4 pb-6 sm:pb-4 border-t border-hairline bg-surface-50 flex flex-wrap items-center justify-end gap-2.5 shrink-0">
                            <button type="button" @click="closeDrawer()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="mode === 'create' ? 'Schedule & Send Invites' : 'Save Meeting Updates'"></button>
                        </div>
                    </form>
                </aside>
            </div>
        </template>
    </div>
</x-layouts.app>
