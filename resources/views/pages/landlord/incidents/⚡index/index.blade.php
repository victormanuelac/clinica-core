<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 lg:p-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-stark-dark pb-4">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-stark-dark">
                Incidentes y mantenimientos globales
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Publica avisos visibles en el banner de clínicas y en la página pública sin PHI.
            </p>
        </div>

        <a
            href="{{ route('status.index') }}"
            target="_blank"
            rel="noopener noreferrer"
            class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3.5 py-2 text-sm font-semibold text-stark-dark shadow-brutal-sm"
        >
            Abrir página pública /estado
        </a>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        @can('create', \App\Models\Tenant::class)
            <form wire:submit="saveIncident" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal lg:col-span-5">
                <div class="flex items-center justify-between border-b-2 border-stark-border pb-3">
                    <h2 class="font-display text-lg font-bold text-stark-dark">
                        {{ $editingId ? 'Actualizar aviso' : 'Declarar incidente o mantenimiento' }}
                    </h2>
                    @if ($editingId)
                        <button type="button" wire:click="startNew" class="text-xs font-semibold text-stark-dark underline">
                            Nuevo
                        </button>
                    @endif
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="inc-kind" class="block text-xs font-semibold text-stark-dark">Tipo</label>
                            <select id="inc-kind" wire:model="kind" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\PlatformIncidentKind::cases() as $k)
                                    <option value="{{ $k->value }}">{{ $k->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="inc-severity" class="block text-xs font-semibold text-stark-dark">Severidad</label>
                            <select id="inc-severity" wire:model="severity" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\PlatformIncidentSeverity::cases() as $s)
                                    <option value="{{ $s->value }}">{{ $s->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="inc-status" class="block text-xs font-semibold text-stark-dark">Estado</label>
                            <select id="inc-status" wire:model="status" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\PlatformIncidentStatus::cases() as $st)
                                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="inc-title" class="block text-xs font-semibold text-stark-dark">Título público</label>
                        <input id="inc-title" type="text" wire:model="title" placeholder="Ej. Intermitencia en pasarela MUV SISPRO" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text" />
                        @error('title') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="inc-message" class="block text-xs font-semibold text-stark-dark">Mensaje para las clínicas (sin PHI)</label>
                        <textarea id="inc-message" wire:model="publicMessage" rows="3" placeholder="Explica el impacto y las acciones en curso..." class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                        @error('publicMessage') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <p class="text-xs font-semibold text-stark-dark">Módulos afectados (vacío aplica a todas las clínicas)</p>
                        <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
                            @foreach ($this->moduleOptions as $modKey => $modLabel)
                                <label class="flex items-center gap-2 text-xs text-stark-text">
                                    <input type="checkbox" wire:model="affectedModules" value="{{ $modKey }}" class="rounded-xs border-2 border-stark-dark" />
                                    <span>{{ $modLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="inc-starts" class="block text-xs font-semibold text-stark-dark">Inicio (COT)</label>
                            <input id="inc-starts" type="datetime-local" wire:model="startsAt" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text" />
                        </div>
                        <div>
                            <label for="inc-ends" class="block text-xs font-semibold text-stark-dark">Fin estimado (opcional)</label>
                            <input id="inc-ends" type="datetime-local" wire:model="endsAt" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text" />
                        </div>
                    </div>

                    <button type="submit" class="mt-2 w-full rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                        {{ $editingId ? 'Guardar cambios' : 'Publicar aviso' }}
                    </button>
                </div>
            </form>
        @endcan

        <div class="flex flex-col gap-3 lg:col-span-7">
            @forelse ($this->incidents as $inc)
                <article wire:key="inc-row-{{ $inc->id }}" class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <span class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 font-semibold text-stark-dark">
                                    {{ $inc->kind->label() }}
                                </span>
                                <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 font-semibold text-stark-dark">
                                    {{ $inc->status->label() }}
                                </span>
                                <span class="font-mono text-xs font-bold text-stark-muted">
                                    {{ $inc->affected_tenants_count }} clínicas afectadas
                                </span>
                            </div>
                            <h3 class="mt-1.5 font-display text-base font-bold text-stark-dark">{{ $inc->title }}</h3>
                        </div>

                        @can('create', \App\Models\Tenant::class)
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="editIncident({{ $inc->id }})" class="rounded-xs border border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark">
                                    Editar
                                </button>
                                @if ($inc->status->isActive())
                                    <button type="button" wire:click="quickResolve({{ $inc->id }})" class="rounded-xs border border-stark-dark bg-stark-dark px-2.5 py-1 text-xs font-semibold text-stark-surface">
                                        Resolver
                                    </button>
                                @endif
                            </div>
                        @endcan
                    </div>
                    <p class="mt-2 whitespace-pre-line text-sm text-stark-text">{{ $inc->public_message }}</p>
                </article>
            @empty
                <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-8 text-center text-sm text-stark-muted">
                    No hay incidentes ni mantenimientos registrados todavía.
                </div>
            @endforelse
        </div>
    </div>
</section>
