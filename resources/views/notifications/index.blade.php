<x-layouts.app
    title="Notifications"
    subtitle="Protocol status updates, intake decisions, and Research Ethics Office correspondence"
>
    <x-slot:actions>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read_all') }}">
                @csrf
                <button type="submit" class="reo-btn reo-btn-secondary reo-btn-sm">
                    <span class="hidden sm:inline">Mark All Read</span>
                    <span class="sm:hidden">Read All</span>
                    <span class="reo-tabular">({{ $unreadCount }})</span>
                </button>
            </form>
        @endif
    </x-slot:actions>

    <div class="space-y-4">
        {{-- Filter Tabs --}}
        <div class="reo-tabs no-scrollbar" role="tablist" aria-label="Filter notifications">
            <a
                href="{{ route('notifications.index', ['filter' => 'all']) }}"
                role="tab"
                aria-selected="{{ $filter !== 'unread' ? 'true' : 'false' }}"
                @class(['reo-tab', 'reo-tab-active' => $filter !== 'unread'])
            >
                All Notifications
            </a>
            <a
                href="{{ route('notifications.index', ['filter' => 'unread']) }}"
                role="tab"
                aria-selected="{{ $filter === 'unread' ? 'true' : 'false' }}"
                @class(['reo-tab', 'reo-tab-active' => $filter === 'unread'])
            >
                <span>Unread</span>
                <span class="text-xs font-bold reo-tabular {{ $unreadCount > 0 ? 'text-crimson' : 'text-ink-muted' }}">
                    ({{ $unreadCount }})
                </span>
            </a>
        </div>

        {{-- Notifications Ledger --}}
        <div class="reo-ledger-wrap">
            @if ($notifications->isEmpty())
                <x-ui.empty-state
                    :title="$filter === 'unread' ? 'No unread notifications' : 'No notifications recorded yet'"
                    :description="$filter === 'unread' ? 'Every notification in your inbox has already been reviewed.' : 'Workflow updates, intake actions, and REO notices will appear here.'"
                >
                    @if ($filter === 'unread')
                        <a href="{{ route('notifications.index') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
                            View All Notifications
                        </a>
                    @endif
                </x-ui.empty-state>
            @else
                <div class="divide-y divide-hairline-subtle">
                    @foreach ($notifications as $notification)
                        <div @class([
                            'p-4 sm:px-5 flex flex-col sm:flex-row sm:items-start justify-between gap-4 transition-colors duration-150',
                            'bg-crimson-50/70' => ! $notification->is_read,
                            'bg-surface-card hover:bg-surface-50' => $notification->is_read,
                        ])>
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    @if (! $notification->is_read)
                                        <span class="reo-status reo-status-action">Unread</span>
                                    @else
                                        <span class="reo-status reo-status-neutral">Read</span>
                                    @endif

                                    @if ($notification->protocol)
                                        <span class="reo-code">{{ $notification->protocol->display_code }}</span>
                                    @endif

                                    <span class="text-xs text-ink-muted reo-tabular">
                                        {{ $notification->created_at?->format('M d, Y g:i A') }}
                                    </span>
                                </div>

                                <h2 class="text-sm font-semibold text-ink leading-snug break-words">
                                    {{ $notification->title }}
                                </h2>

                                <p class="text-sm text-ink-secondary max-w-[75ch] leading-relaxed break-words">
                                    {{ $notification->message }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0 sm:self-start">
                                @if (filled($notification->action_url))
                                    <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                        @csrf
                                        <input type="hidden" name="redirect" value="1">
                                        <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm">
                                            Open Record
                                        </button>
                                    </form>
                                @endif

                                @if (! $notification->is_read)
                                    <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                        @csrf
                                        <button type="submit" class="reo-btn reo-btn-secondary reo-btn-sm">
                                            Mark Read
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($notifications->hasPages())
                    <div class="px-5 py-3.5 border-t border-hairline-subtle bg-surface-50">
                        {{ $notifications->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
