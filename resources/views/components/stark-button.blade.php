@props([
    'variant' => 'brand',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'busy' => null,
])

@php
    $variantClasses = match ($variant) {
        'secondary' => 'bg-stark-secondary text-stark-surface hover:bg-stark-secondary/90 shadow-brutal-btn',
        'white' => 'bg-stark-surface text-stark-text hover:bg-stark-surface2 shadow-brutal-btn',
        'dark' => 'bg-stark-dark text-stark-surface hover:bg-stark-text shadow-brutal-btn',
        'accent' => 'bg-stark-accent-bg text-stark-dark hover:bg-stark-warning/40 shadow-brutal-accent',
        'warning' => 'bg-stark-warning text-stark-dark hover:bg-stark-warning/85 shadow-brutal-btn',
        'danger' => 'bg-stark-danger text-stark-surface hover:bg-stark-danger/90 shadow-brutal-btn',
        'success' => 'bg-stark-success text-stark-surface hover:bg-stark-success/90 shadow-brutal-btn',
        default => 'bg-stark-brand text-stark-surface hover:bg-stark-primary-l shadow-brutal-btn',
    };

    $sizeClasses = match ($size) {
        'sm' => 'px-3 py-1.5 text-xs',
        'lg' => 'px-5 py-3 text-sm',
        // unslop-anything-ignore off-grid-spacing
        default => 'px-[18px] py-[9px] text-xs',
    };

    // unslop-anything-ignore tracked-caps-label hover-scale
    $baseClasses = 'inline-flex items-center justify-center gap-2 rounded-[6px] border-[2.5px] border-stark-dark font-display font-bold uppercase tracking-wider cursor-pointer select-none transition-[transform,box-shadow,background-color] duration-150 hover:-translate-y-0.5 hover:shadow-brutal active:translate-y-0.5 active:shadow-brutal-sm focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark focus-visible:ring-offset-2 focus-visible:ring-offset-stark-bg disabled:opacity-60 disabled:pointer-events-none motion-reduce:transition-none';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$baseClasses, $variantClasses, $sizeClasses]) }}>
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($busy) x-bind:disabled="{{ $busy }}" @endif
        {{ $attributes->class([$baseClasses, $variantClasses, $sizeClasses]) }}
    >
        @if ($busy)
            <span x-show="{{ $busy }}" x-cloak class="inline-block size-3.5 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
        @endif
        {{ $slot }}
    </button>
@endif
