@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-1.5 text-center">
    {{-- unslop-anything-ignore heavy-weight --}}
    <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark">{{ $title }}</h1>
    <p class="text-sm text-stark-muted">{{ $description }}</p>
</div>
