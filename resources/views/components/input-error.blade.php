@props([
    'messages' => [],
    'id' => null,
])

@php
    $items = collect($messages)->flatten()->filter()->all();
@endphp

@if ($items !== [])
    <ul @if ($id) id="{{ $id }}" @endif {{ $attributes->class('mt-1.5 space-y-1 text-xs font-medium text-stark-danger') }}>
        @foreach ($items as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
