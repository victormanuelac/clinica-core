<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 lg:p-6">
    <div class="border-b-2 border-stark-dark pb-4">
        <h1 class="font-display text-2xl font-bold tracking-tight text-stark-dark">
            Centro de ayuda y micro-capacitaciones
        </h1>
        <p class="mt-1 text-sm text-stark-muted">
            Administra guías contextuales filtradas por ruta, rol y plan SaaS, y revisa borradores promovidos desde tickets.
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        @can('create', \App\Models\Tenant::class)
            <form wire:submit="saveArticle" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal lg:col-span-5">
                <div class="flex items-center justify-between border-b-2 border-stark-border pb-3">
                    <h2 class="font-display text-lg font-bold text-stark-dark">
                        {{ $editingId ? 'Editar guía' : 'Nueva guía o capacitación' }}
                    </h2>
                    @if ($editingId)
                        <button type="button" wire:click="startNew" class="text-xs font-semibold text-stark-dark underline">
                            Nueva
                        </button>
                    @endif
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <div>
                        <label for="help-title" class="block text-xs font-semibold text-stark-dark">Título</label>
                        <input id="help-title" type="text" wire:model="title" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text" />
                        @error('title') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="help-kind" class="block text-xs font-semibold text-stark-dark">Tipo</label>
                            <select id="help-kind" wire:model="kind" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\HelpArticleKind::cases() as $k)
                                    <option value="{{ $k->value }}">{{ $k->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="help-minutes" class="block text-xs font-semibold text-stark-dark">Minutos</label>
                            <input id="help-minutes" type="number" min="1" max="60" wire:model="estimatedMinutes" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text" />
                        </div>
                        <div>
                            <label for="help-order" class="block text-xs font-semibold text-stark-dark">Orden</label>
                            <input id="help-order" type="number" min="0" wire:model="sortOrder" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text" />
                        </div>
                    </div>

                    <div>
                        <label for="help-summary" class="block text-xs font-semibold text-stark-dark">Resumen breve</label>
                        <input id="help-summary" type="text" wire:model="summary" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs text-stark-text" />
                    </div>

                    <div>
                        <label for="help-content" class="block text-xs font-semibold text-stark-dark">Contenido paso a paso (sin datos de clínica ni PHI)</label>
                        <textarea id="help-content" wire:model="contentMarkdown" rows="5" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                        @error('contentMarkdown') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="help-routes" class="block text-xs font-semibold text-stark-dark">Rutas contextuales (separadas por coma)</label>
                        <input id="help-routes" type="text" wire:model="targetRoutesText" placeholder="rips.index, contracts.index" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 font-mono text-xs text-stark-text" />
                    </div>

                    <div>
                        <label for="help-feature" class="block text-xs font-semibold text-stark-dark">Feature flag del plan</label>
                        <select id="help-feature" wire:model="requiredFeature" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                            @foreach ($this->featureOptions as $fk => $fl)
                                <option value="{{ $fk }}">{{ $fl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="help-video" class="block text-xs font-semibold text-stark-dark">Enlace de micro-video (opcional)</label>
                        <input id="help-video" type="url" wire:model="videoUrl" placeholder="https://..." class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs text-stark-text" />
                        @error('videoUrl') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <p class="text-xs font-semibold text-stark-dark">Roles objetivo (vacío aplica a todos)</p>
                        <div class="mt-1.5 grid gap-1.5 sm:grid-cols-2">
                            @foreach ($this->roleOptions as $role)
                                <label class="flex items-center gap-2 text-xs text-stark-text">
                                    <input type="checkbox" wire:model="targetRoles" value="{{ $role->value }}" class="rounded-xs border-2 border-stark-dark" />
                                    <span>{{ $role->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3 text-xs">
                        <label class="flex items-start gap-2 font-semibold text-stark-dark">
                            <input type="checkbox" wire:model="noPhiVerified" class="mt-0.5 rounded-xs border-2 border-stark-dark" />
                            <span>Confirmo revisión Cero PHI: no contiene datos de clínicas ni pacientes.</span>
                        </label>
                        @error('noPhiVerified') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror

                        <label class="mt-2 flex items-center gap-2 font-semibold text-stark-dark">
                            <input type="checkbox" wire:model="isPublished" class="rounded-xs border-2 border-stark-dark" />
                            <span>Publicar inmediatamente en las clínicas</span>
                        </label>
                    </div>

                    <button type="submit" class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                        Guardar guía
                    </button>
                </div>
            </form>
        @endcan

        <div class="flex flex-col gap-3 lg:col-span-7">
            @forelse ($this->articles as $article)
                <article wire:key="help-row-{{ $article->id }}" class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="rounded-xs border border-stark-dark px-2 py-0.5 font-semibold {{ $article->is_published ? 'bg-stark-surface2 text-stark-dark' : 'bg-stark-warning/20 text-stark-dark' }}">
                                    {{ $article->is_published ? 'Publicada' : 'Borrador pendiente de revisión' }}
                                </span>
                                <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 font-semibold text-stark-dark">
                                    {{ $article->kind->label() }} ({{ $article->estimated_minutes }} min)
                                </span>
                                @if ($article->sourceTicket)
                                    <span class="font-mono text-stark-muted">Desde {{ $article->sourceTicket->ticket_number }}</span>
                                @endif
                            </div>
                            <h3 class="mt-1.5 font-display text-base font-bold text-stark-dark">{{ $article->title }}</h3>
                        </div>

                        @can('create', \App\Models\Tenant::class)
                            <button type="button" wire:click="editArticle({{ $article->id }})" class="rounded-xs border border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark">
                                Editar
                            </button>
                        @endcan
                    </div>
                    @if ($article->summary)
                        <p class="mt-1.5 text-xs text-stark-muted">{{ $article->summary }}</p>
                    @endif
                </article>
            @empty
                <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-8 text-center text-sm text-stark-muted">
                    No hay artículos de ayuda registrados todavía.
                </div>
            @endforelse
        </div>
    </div>
</section>
