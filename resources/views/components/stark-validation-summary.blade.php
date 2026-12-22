@if ($errors->any())
    <div
        role="alert"
        class="rounded-[6px] border-2 border-stark-danger bg-stark-danger-bg px-4 py-3 text-xs text-stark-danger shadow-brutal-sm"
    >
        <p class="font-display font-bold">Revisa los siguientes requisitos antes de continuar</p>
        <ul class="mt-1.5 list-disc space-y-1 ps-5">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
