@php
    $endpoint = route('notifications.index');
    $markReadTemplate = url('/notifications/{id}/read');
    $markAllUrl = route('notifications.read_all');
    $initialUnread = (int) ($unreadCount ?? 0);
    $initialItems = collect($headerNotifications ?? [])->map(static fn ($n): array => [
        'id' => $n->id,
        'protocol_id' => $n->protocol_id,
        'protocol_code' => null,
        'title' => $n->title,
        'message' => $n->message,
        'type' => $n->type,
        'action_url' => $n->action_url,
        'is_read' => (bool) $n->is_read,
        'read_at' => $n->read_at?->toIso8601String(),
        'created_at' => $n->created_at?->toIso8601String(),
    ])->values()->all();
@endphp

<div
    x-data="reoNotifications({
        endpoint: @js($endpoint),
        markReadUrlTemplate: @js($markReadTemplate),
        markAllReadUrl: @js($markAllUrl),
        pollIntervalMs: 30000,
        initialUnread: {{ $initialUnread }},
        initialItems: @js($initialItems)
    })"
    @keydown.escape.window="close()"
    class="relative"
>
    <button
        type="button"
        @click="toggle()"
        class="reo-btn-icon relative"
        aria-label="Notifications"
        :aria-expanded="open.toString()"
        aria-haspopup="true"
    >
        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
        </svg>

        <span
            x-show="unreadCount > 0"
            x-cloak
            x-text="unreadCount > 99 ? '99+' : unreadCount"
            class="absolute top-1 right-1 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-crimson text-white text-[10px] font-bold leading-none reo-tabular"
        ></span>
    </button>

    {{-- Notification Popover (Viewport-Safe on 360px Mobile & Anchored Right on Desktop) --}}
    <div
        x-show="open"
        x-cloak
        @click.outside="close()"
        x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
        x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition-[opacity,transform] duration-140 ease-in"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.98]"
        class="fixed inset-x-3 top-[calc(4rem+env(safe-area-inset-top,0px))] sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-[23rem] rounded-2xl bg-surface-card text-ink shadow-ledger-overlay z-50 overflow-hidden"
        role="region"
        aria-label="Recent notifications"
    >
        <div class="flex items-center justify-between gap-2 px-4 py-3 border-b border-hairline-subtle bg-surface-50">
            <div class="flex items-center gap-2">
                <span class="font-heading text-xs font-bold uppercase tracking-wider text-ink">Notifications</span>
                <span
                    x-show="unreadCount > 0"
                    x-cloak
                    class="text-xs font-semibold text-crimson reo-tabular"
                    x-text="unreadCount + ' unread'"
                ></span>
            </div>

            <button
                type="button"
                x-show="unreadCount > 0"
                x-cloak
                @click="markAllRead()"
                class="min-h-[32px] px-2 -mr-2 rounded-md text-xs font-semibold text-crimson hover:bg-crimson-50 hover:text-crimson-hover transition-colors duration-150"
            >
                Mark all read
            </button>
        </div>

        <div class="max-h-80 overflow-y-auto overscroll-contain divide-y divide-hairline-subtle">
            <template x-if="loading && items.length === 0">
                <div class="px-4 py-6 text-center text-xs text-ink-muted flex items-center justify-center gap-2">
                    <span class="reo-spinner text-crimson" aria-hidden="true"></span>
                    <span>Loading updates...</span>
                </div>
            </template>

            <template x-if="!loading && items.length === 0">
                <div class="px-4 py-8 text-center">
                    <p class="text-sm font-semibold text-ink">You are all caught up</p>
                    <p class="mt-1 text-xs text-ink-muted">Protocol updates and REO notices will appear here.</p>
                </div>
            </template>

            <template x-for="item in items.slice(0, 8)" :key="item.id">
                <button
                    type="button"
                    @click="markRead(item.id, item.action_url || null)"
                    class="w-full text-left px-4 py-3 hover:bg-surface-50 transition-colors duration-150 flex flex-col gap-1"
                    :class="!item.is_read ? 'bg-crimson-50/75' : 'bg-surface-card'"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span
                            class="text-xs font-semibold leading-snug text-ink"
                            x-text="item.title"
                        ></span>
                        <span class="text-[11px] text-ink-muted shrink-0 reo-tabular" x-text="timeAgo(item.created_at)"></span>
                    </div>

                    <p class="text-xs text-ink-secondary line-clamp-2 leading-relaxed" x-text="item.message"></p>

                    <div class="flex items-center justify-between gap-2 mt-0.5">
                        <span x-show="item.protocol_code" class="reo-code !text-[10px]" x-text="item.protocol_code"></span>
                        <span x-show="!item.is_read" class="text-[10px] font-bold uppercase tracking-wider text-crimson ml-auto">Unread</span>
                    </div>
                </button>
            </template>
        </div>

        <div class="px-4 py-2.5 border-t border-hairline-subtle bg-surface-50 text-center">
            <a
                href="{{ route('notifications.index') }}"
                @click="close()"
                class="inline-flex items-center justify-center min-h-[36px] text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150"
            >
                View all notifications
            </a>
        </div>
    </div>
</div>
