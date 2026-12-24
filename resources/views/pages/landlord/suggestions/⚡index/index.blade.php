<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 lg:p-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-stark-dark pb-4">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-stark-dark">
                Tablero de sugerencias (moderación Landlord)
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Aprueba, planifica o descarta propuestas de mejora antes de hacerlas visibles de forma anónima para todas las clínicas.
            </p>
        </div>

        <div>
            <label for="sug-status-filter" class="sr-only">Filtrar por estado</label>
            <select id="sug-status-filter" wire:model.live="statusFilter" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
                <option value="">Todos los estados</option>
                @foreach (\App\Enums\SupportSuggestionStatus::cases() as $st)
                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="flex flex-col gap-4">
        @forelse ($this->suggestions as $item)
            <article wire:key="mod-sug-{{ $item->id }}" class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-5 shadow-brutal-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 font-mono font-bold text-stark-dark">
                                {{ $item->votes_count }} votos
                            </span>
                            <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 font-semibold text-stark-dark">
                                {{ $item->category->label() }}
                            </span>
                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 font-semibold text-stark-dark">
                                {{ $item->status->label() }}
                            </span>
                            <span class="text-stark-muted">
                                Origen interno: {{ $item->tenant?->name }} (oculto para otras clínicas)
                            </span>
                        </div>
                        <h2 class="mt-2 font-display text-base font-bold text-stark-dark">{{ $item->title }}</h2>
                        <p class="mt-1 whitespace-pre-line text-sm text-stark-text">{{ $item->description }}</p>
                    </div>
                </div>

                @can('create', \App\Models\Tenant::class)
                    <form wire:submit="moderate({{ $item->id }})" class="mt-4 grid gap-3 border-t-2 border-stark-border pt-3 sm:grid-cols-12">
                        <div class="sm:col-span-3">
                            <label for="mod-status-{{ $item->id }}" class="block text-[11px] font-semibold text-stark-dark">Estado público</label>
                            <select id="mod-status-{{ $item->id }}" wire:model="statuses.{{ $item->id }}" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\SupportSuggestionStatus::cases() as $st)
                                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-7">
                            <label for="mod-note-{{ $item->id }}" class="block text-[11px] font-semibold text-stark-dark">Nota pública de producto (opcional, sin PHI)</label>
                            <input id="mod-note-{{ $item->id }}" type="text" wire:model="notes.{{ $item->id }}" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs text-stark-text" />
                        </div>
                        <div class="flex items-end sm:col-span-2">
                            <button type="submit" class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3 py-1.5 text-xs font-semibold text-stark-surface">
                                Guardar
                            </button>
                        </div>
                    </form>
                @endcan
            </article>
        @empty
            <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-8 text-center text-sm text-stark-muted">
                No hay sugerencias registradas con este filtro.
            </div>
        @endforelse
    </div>
</section>
