@props([
    'name' => 'q',
    'placeholder' => 'Buscar paciente, cédula o código',
    'ariaLabel' => 'Buscar en el listado',
    'value' => null,
])

<div class="relative flex items-center">
    <flux:icon.magnifying-glass class="pointer-events-none absolute start-3 size-4 text-stark-muted" />
    <input
        type="search"
        name="{{ $name }}"
        value="{{ $value ?? request($name) }}"
        aria-label="{{ $ariaLabel }}"
        placeholder="{{ $placeholder }}"
        {{ $attributes->class('w-full rounded-sm border-2 border-stark-border bg-stark-surface py-2 ps-9 pe-3 text-base sm:text-sm text-stark-text placeholder:text-stark-muted/80 transition-[border-color,box-shadow] duration-150 focus:outline-hidden focus:border-stark-dark focus:shadow-brutal-sm motion-reduce:transition-none') }}
    />
</div>
