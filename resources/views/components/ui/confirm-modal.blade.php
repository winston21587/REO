<div
    x-data
    x-show="$store.confirm.open"
    x-cloak
    class="fixed inset-0 z-[80] flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="reo-confirm-title"
    aria-describedby="reo-confirm-message"
>
    {{-- Frosted Scrim --}}
    <div
        x-show="$store.confirm.open"
        x-transition:enter="transition-opacity duration-200 reo-ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-150 ease-in"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="$store.confirm.cancel()"
        class="reo-modal-backdrop"
        aria-hidden="true"
    ></div>

    {{-- Confirmation Modal Dialog --}}
    <div
        x-show="$store.confirm.open"
        x-transition:enter="transition-[opacity,transform] duration-200 reo-ease-out"
        x-transition:enter-start="opacity-0 scale-[0.97] translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition-[opacity,transform] duration-150 ease-in"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-[0.97] translate-y-1"
        class="reo-modal p-6"
    >
        <div class="space-y-2">
            <h2 id="reo-confirm-title" class="font-heading text-lg font-bold text-ink" x-text="$store.confirm.title"></h2>
            <p id="reo-confirm-message" class="text-sm text-ink-secondary leading-relaxed" x-text="$store.confirm.message"></p>
        </div>

        <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
            <button
                type="button"
                @click="$store.confirm.cancel()"
                class="reo-btn reo-btn-secondary w-full sm:w-auto"
                x-text="$store.confirm.cancelText"
            ></button>

            <button
                type="button"
                @click="$store.confirm.accept()"
                class="reo-btn w-full sm:w-auto"
                :class="{
                    'reo-btn-danger': $store.confirm.variant === 'danger',
                    'reo-btn-success': $store.confirm.variant === 'success',
                    'reo-btn-primary': $store.confirm.variant !== 'danger' && $store.confirm.variant !== 'success'
                }"
                x-text="$store.confirm.confirmText"
            ></button>
        </div>
    </div>
</div>
