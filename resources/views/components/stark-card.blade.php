@props([
    'contentClass' => 'p-5',
])

<div {{ $attributes->class('rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal overflow-hidden') }}>
    @isset($header)
        <div class="border-b-[2.5px] border-stark-dark bg-stark-dark px-5 py-3 text-stark-surface">
            {{ $header }}
        </div>
    @endisset

    <div class="{{ $contentClass }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t-2 border-stark-border bg-stark-surface2 px-5 py-3">
            {{ $footer }}
        </div>
    @endisset
</div>
