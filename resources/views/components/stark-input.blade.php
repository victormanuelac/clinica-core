@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'hint' => null,
    'required' => false,
])

@php
    $inputId = $id ?? ($name ? str_replace(['[', ']'], ['-', ''], $name) : 'input-'.\Illuminate\Support\Str::random(6));
    $errorKey = $name ?? $attributes->wire('model')->value();
    $hasError = $errorKey && isset($errors) && $errors->has($errorKey);
    $describedBy = collect([
        $hint ? $inputId.'-hint' : null,
        $hasError ? $inputId.'-error' : null,
    ])->filter()->implode(' ');
@endphp

<div class="grid gap-1.5">
    @if ($label)
        <x-input-label :for="$inputId" :value="$label" :required="$required" />
    @endif

    <input
        id="{{ $inputId }}"
        type="{{ $type }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($required) required @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->class([
            'w-full rounded-sm border-2 bg-stark-surface px-3 py-2 text-base sm:text-sm text-stark-text placeholder:text-stark-muted/80 transition-[border-color,box-shadow] duration-150 focus:outline-hidden focus:border-stark-dark focus:shadow-brutal-sm disabled:cursor-not-allowed disabled:bg-stark-surface2 disabled:text-stark-muted motion-reduce:transition-none',
            'border-stark-danger' => $hasError,
            'border-stark-border' => ! $hasError,
        ]) }}
    />

    @if ($hint)
        <p id="{{ $inputId }}-hint" class="text-xs text-stark-muted">{{ $hint }}</p>
    @endif

    @if ($hasError)
        <x-input-error :id="$inputId.'-error'" :messages="$errors->get($errorKey)" />
    @endif
</div>
