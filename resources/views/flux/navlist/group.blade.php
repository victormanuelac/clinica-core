@props([
    'expandable' => false,
    'expanded' => true,
    'heading' => null,
])

<?php if ($expandable && $heading): ?>

<ui-disclosure
    {{ $attributes->class('group/disclosure') }}
    @if ($expanded === true) open @endif
    data-flux-navlist-group
>
    <button
        type="button"
        class="group/disclosure-button mb-0.5 flex h-10 w-full items-center gap-3 rounded-[6px] px-3 text-stark-muted transition-colors hover:bg-stark-surface2 hover:text-stark-text lg:h-8 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
    >
        <flux:icon.chevron-down class="hidden size-3.5 shrink-0 group-data-open/disclosure-button:block" />
        <flux:icon.chevron-right class="block size-3.5 shrink-0 group-data-open/disclosure-button:hidden" />

        <span class="text-sm font-medium leading-none">{{ $heading }}</span>
    </button>

    <div class="relative hidden space-y-0.5 ps-7 data-open:block" @if ($expanded === true) data-open @endif>
        <div class="absolute inset-y-1 start-0 ms-4 w-px bg-stark-border"></div>

        {{ $slot }}
    </div>
</ui-disclosure>

<?php elseif ($heading): ?>

<div {{ $attributes->class('block space-y-1') }}>
    <div class="px-2 pt-3 pb-1">
        <div class="text-xs font-semibold text-stark-muted">{{ $heading }}</div>
    </div>

    <div class="space-y-0.5">
        {{ $slot }}
    </div>
</div>

<?php else: ?>

<div {{ $attributes->class('block space-y-0.5') }}>
    {{ $slot }}
</div>

<?php endif; ?>
