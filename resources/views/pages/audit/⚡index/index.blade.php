<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Bitácora de auditoría clínica</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Registro inmutable de solo inserción por clínica, usuario, dirección IP y evento normativo (Ley 23/1981 y Res. 1995/1999)
            </p>
        </div>

        <x-status-badge variant="success">Registro inmutable · Sin PHI</x-status-badge>
    </div>

    <x-stark-card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-stark-search name="search" wire:model.live.debounce.300ms="search" placeholder="Filtrar por entidad o IP..." aria-label="Buscar registros de auditoría" />

            <x-stark-select name="actionFilter" wire:model.live="actionFilter" label="Tipo de evento">
                <option value="">Todas las acciones</option>
                @foreach ($this->actions as $action)
                    <option value="{{ $action->value }}">{{ $action->label() }}</option>
                @endforeach
            </x-stark-select>

            <div class="flex items-end justify-end">
                <span class="font-mono text-xs tabular-nums text-stark-muted">
                    Mostrando hasta {{ $this->logs->count() }} eventos recientes
                </span>
            </div>
        </div>
    </x-stark-card>

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Fecha (Bogotá)</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Usuario</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Entidad auditada</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">IP / Metadatos</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->logs as $log)
                        <tr wire:key="audit-{{ $log->id }}" class="bg-stark-surface">
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-dark">
                                {{ $log->created_at->setTimezone($this->displayTimezone())->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge variant="info">{{ $log->action->label() }}</x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-xs font-semibold text-stark-dark">
                                {{ $log->user?->name ?? 'Sistema / Job' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-stark-muted">
                                {{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-stark-muted">
                                <span>{{ $log->ip_address ?? 'CLI/Queue' }}</span>
                                @if (! empty($log->metadata))
                                    <p class="mt-0.5 truncate max-w-xs">{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay eventos de auditoría que coincidan con el filtro aplicado.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
