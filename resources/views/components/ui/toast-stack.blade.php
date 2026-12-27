@php
    $flashToasts = [];

    if (session()->has('success')) {
        $flashToasts[] = [
            'type' => 'success',
            'title' => 'Completed',
            'message' => (string) session('success'),
        ];
    }
    if (session()->has('error')) {
        $flashToasts[] = [
            'type' => 'error',
            'title' => 'Action Needed',
            'message' => (string) session('error'),
        ];
    }
    if (session()->has('warning')) {
        $flashToasts[] = [
            'type' => 'warning',
            'title' => 'Notice',
            'message' => (string) session('warning'),
        ];
    }
    if (session()->has('info')) {
        $flashToasts[] = [
            'type' => 'info',
            'title' => 'Update',
            'message' => (string) session('info'),
        ];
    }
    if (session()->has('status')) {
        $flashToasts[] = [
            'type' => 'info',
            'title' => 'Status',
            'message' => (string) session('status'),
        ];
    }
@endphp

@if (! empty($flashToasts))
    <script>
        (function () {
            const flashes = @json($flashToasts);
            if (typeof window.reoToast === 'function') {
                flashes.forEach((t) => window.reoToast(t.type, t.title, t.message));
            } else {
                window.__REO_FLASH_TOASTS__ = (window.__REO_FLASH_TOASTS__ || []).concat(flashes);
            }
        })();
    </script>
@endif

<div
    x-data
    class="reo-toast-stack z-[90]"
    aria-live="polite"
    aria-atomic="false"
>
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div
            @mouseenter="$store.toasts.pause(toast.id)"
            @mouseleave="$store.toasts.resume(toast.id)"
            x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
            x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition-[opacity,transform] duration-150 ease-in"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-2 scale-[0.98]"
            class="reo-toast"
            role="status"
        >
            <div class="shrink-0 mt-0.5" aria-hidden="true">
                <template x-if="toast.type === 'success'">
                    <svg class="w-5 h-5 text-status-approved" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </template>
                <template x-if="toast.type === 'error'">
                    <svg class="w-5 h-5 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                    </svg>
                </template>
                <template x-if="toast.type === 'warning'">
                    <svg class="w-5 h-5 text-status-triage" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </template>
                <template x-if="toast.type === 'info'">
                    <svg class="w-5 h-5 text-status-assigned" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                </template>
            </div>

            <div class="min-w-0 flex-1">
                <p x-show="toast.title" class="text-xs font-bold uppercase tracking-wider text-ink" x-text="toast.title"></p>
                <p x-show="toast.message" class="text-sm text-ink-secondary mt-0.5 break-words leading-snug" x-text="toast.message"></p>
            </div>

            <button
                type="button"
                @click="$store.toasts.dismiss(toast.id)"
                class="shrink-0 inline-flex items-center justify-center w-8 h-8 -mr-1 -mt-1 rounded-lg text-ink-muted hover:text-ink hover:bg-surface-muted transition-colors duration-150"
                aria-label="Dismiss notification"
            >
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </template>
</div>
