<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Bitácora inmutable Landlord
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Registro append-only protegido por triggers SQL (Cero PHI clínica)
            </p>
        </div>

        <x-stark-button type="button" variant="dark" size="sm" wire:click="exportCsv" data-test="export-landlord-audit-csv">
            <flux:icon.arrow-down-tray class="size-4" />
            Exportar CSV
        </x-stark-button>
    </div>

    <x-stark-card contentClass="p-4">
        <div class="grid gap-4 sm:grid-cols-4">
            <div class="sm:col-span-2">
                <x-stark-search
                    name="search"
                    wire:model.live.debounce.200ms="search"
                    placeholder="Buscar por operador o clínica..."
                    ariaLabel="Buscar en bitácora Landlord"
                />
            </div>

            <x-stark-select name="actionFilter" wire:model.live="actionFilter" aria-label="Filtrar acción">
                <option value="all">Acción: Todas</option>
                @foreach (\App\Enums\LandlordAuditAction::cases() as $act)
                    <option value="{{ $act->value }}">{{ $act->label() }}</option>
                @endforeach
            </x-stark-select>

            <x-stark-select name="sourceFilter" wire:model.live="sourceFilter" aria-label="Filtrar origen">
                <option value="all">Origen: Todos</option>
                <option value="user">Operador humano</option>
                <option value="fluvia_webhook">Webhook Fluvia</option>
                <option value="scheduler">Ciclo automático</option>
            </x-stark-select>
        </div>
    </x-stark-card>

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Fecha (COT)</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Operador / Origen</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Clínica</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->logs as $log)
                        <tr wire:key="laudit-{{ $log->id }}" class="hover:bg-stark-surface2/60">
                            <td class="px-4 py-2.5 font-mono text-xs tabular-nums text-stark-muted">
                                {{ $log->occurred_at->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="px-4 py-2.5 text-xs">
                                <p class="font-medium text-stark-dark">{{ $log->actor?->name ?? 'Sistema automatizado' }}</p>
                                <p class="font-mono text-[11px] text-stark-muted">{{ $log->source }}</p>
                            </td>
                            <td class="px-4 py-2.5 text-xs font-medium text-stark-text">
                                {{ $log->action->label() }}
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs text-stark-dark">
                                {{ $log->targetTenant?->subdomain ?? 'Global' }}
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs tabular-nums text-stark-muted">
                                {{ $log->ip_address ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay eventos coincidentes en la bitácora del Landlord.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->logs->hasPages())
            <div class="border-t-2 border-stark-border px-4 py-3">
                {{ $this->logs->links() }}
            </div>
        @endif
    </x-stark-card>
</section>
