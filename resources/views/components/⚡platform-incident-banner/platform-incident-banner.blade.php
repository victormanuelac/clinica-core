<div>
    @if ($this->activeIncidents->isNotEmpty())
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-2 px-4 pt-3 lg:px-6">
            @foreach ($this->activeIncidents as $entry)
                @php($inc = $entry['incident'])
                <div wire:key="incident-banner-{{ $inc->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-2 border-stark-dark px-4 py-2.5 text-xs shadow-brutal-sm {{ $inc->severity->value === 'outage' ? 'bg-stark-danger/15 text-stark-dark' : 'bg-stark-warning/20 text-stark-dark' }}">
                    <div class="flex flex-col gap-0.5">
                        <p class="font-display font-bold text-stark-dark">
                            [{{ $inc->kind->label() }}] {{ $inc->title }} ({{ $inc->status->label() }})
                        </p>
                        <p class="text-stark-text">{{ $inc->public_message }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($entry['already_reported'])
                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-2.5 py-1 font-semibold text-stark-dark">
                                Afectación reportada
                            </span>
                        @else
                            <button
                                type="button"
                                wire:click="reportAffected({{ $inc->id }})"
                                class="rounded-xs border-2 border-stark-dark bg-stark-dark px-2.5 py-1 font-semibold text-stark-surface"
                            >
                                Me afecta también
                            </button>
                        @endif
                        <a
                            href="{{ route('status.index') }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-xs border-2 border-stark-dark bg-stark-surface px-2.5 py-1 font-semibold text-stark-dark"
                        >
                            Ver estado
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
