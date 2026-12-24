@props([
    'name',
    'title' => '',
    'maxWidth' => 'lg',
])

@php
    $widthClass = match ($maxWidth) {
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'xl' => 'max-w-xl',
        '2xl' => 'max-w-2xl',
        default => 'max-w-lg',
    };
    $titleId = 'modal-title-'.\Illuminate\Support\Str::slug($name);
@endphp

<div
    x-data="{
        open: false,
        trapFocus(event) {
            const panel = this.$refs.panel;
            if (! panel) return;
            const focusables = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex=\'-1\'])'))
                .filter((el) => el.offsetParent !== null);
            if (focusables.length === 0) {
                event.preventDefault();
                panel.focus();
                return;
            }
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (event.shiftKey && (document.activeElement === first || document.activeElement === panel)) {
                event.preventDefault();
                last.focus();
            } else if (! event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        },
        init() {
            this.$watch('open', (value) => {
                document.body.classList.toggle('overflow-hidden', value);
                if (value) {
                    this.$nextTick(() => this.$refs.panel?.focus());
                }
            });
        },
    }"
    x-on:open-stark-modal.window="if ($event.detail === '{{ $name }}') open = true"
    x-on:close-stark-modal.window="if ($event.detail === '{{ $name }}') open = false"
    x-on:keydown.escape.window="open = false"
    x-on:keydown.tab="if (open) trapFocus($event)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center bg-stark-dark/55 p-4"
    role="dialog"
    aria-modal="true"
    @if ($title !== '') aria-labelledby="{{ $titleId }}" @endif
>
    <div
        x-ref="panel"
        tabindex="-1"
        x-on:click.outside="open = false"
        class="w-full {{ $widthClass }} rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal-lg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-brand"
    >
        @if ($title !== '')
            <div class="flex items-center justify-between gap-4 border-b-[2.5px] border-stark-dark bg-stark-dark px-5 py-3 text-stark-surface">
                <h2 id="{{ $titleId }}" class="font-display text-base font-bold">{{ $title }}</h2>
                <button
                    type="button"
                    x-on:click="open = false"
                    aria-label="Cerrar ventana"
                    class="rounded-sm p-1 text-stark-surface/80 transition-colors hover:bg-stark-surface/15 hover:text-stark-surface focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-surface"
                >
                    <flux:icon.x-mark class="size-4" />
                </button>
            </div>
        @endif

        <div class="p-5">
            {{ $slot }}
        </div>
    </div>
</div>
