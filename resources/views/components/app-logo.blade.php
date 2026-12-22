@props([
    'sidebar' => false,
])

@if ($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'App Clínica')" {{ $attributes->class('font-display font-bold text-stark-text') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-[6px] border-2 border-stark-dark bg-stark-brand text-stark-surface shadow-brutal-sm">
            <x-app-logo-icon class="size-4 text-stark-surface" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'App Clínica')" {{ $attributes->class('font-display font-bold text-stark-text') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-[6px] border-2 border-stark-dark bg-stark-brand text-stark-surface shadow-brutal-sm">
            <x-app-logo-icon class="size-4 text-stark-surface" />
        </x-slot>
    </flux:brand>
@endif
