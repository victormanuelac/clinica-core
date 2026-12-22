@props([
    'variant' => 'neutral',
    'color' => null,
])

@php
    $variantClasses = match ($variant) {
        'success' => 'bg-stark-success-bg text-stark-success border-stark-dark',
        'danger' => 'bg-stark-danger-bg text-stark-danger border-stark-dark',
        'warning' => 'bg-stark-warning text-stark-dark border-stark-dark',
        'accent' => 'bg-stark-accent-bg text-stark-accent border-stark-dark',
        'info' => 'bg-stark-info-bg text-stark-info border-stark-dark',
        'alt' => 'bg-stark-alt-bg text-stark-alt border-stark-dark',
        default => 'bg-stark-surface2 text-stark-text border-stark-dark',
    };

    // unslop-anything-ignore tracked-caps-label
    $baseClasses = 'inline-flex items-center gap-1.5 rounded-xs border-2 px-2 py-0.5 font-display text-[11px] font-bold uppercase tracking-wider shadow-brutal-sm';

    $inlineStyle = $color
        ? 'background-color: '.$color.'; color: '.\App\Support\Ui\ContrastColor::forHex($color).';'
        : null;
@endphp

<span
    @if ($inlineStyle) style="{{ $inlineStyle }}" @endif
    {{ $attributes->class([
        $baseClasses,
        $color ? 'border-stark-dark' : $variantClasses,
    ]) }}
>
    {{ $slot }}
</span>
