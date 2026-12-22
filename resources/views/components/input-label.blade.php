@props([
    'for' => null,
    'value' => null,
    'required' => false,
])

<label
    @if ($for) for="{{ $for }}" @endif
    {{ $attributes->class('block text-sm font-medium text-stark-text') }}
>
    {{ $value ?? $slot }}
    @if ($required)
        <span class="text-stark-danger" aria-hidden="true">*</span>
    @endif
</label>
