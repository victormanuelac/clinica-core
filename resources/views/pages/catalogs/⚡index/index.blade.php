<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Catálogos CIE, CUPS y CUM</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Consulta oficial de diagnósticos CIE-10, CIE-11, procedimientos CUPS y medicamentos CUM / IUM / DCI (Res. 948 de 2026). Administrados de forma centralizada por el operador Landlord.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-status-badge variant="info">SISPRO / OMS · Solo lectura</x-status-badge>
        </div>
    </div>

    <x-stark-card contentClass="p-4">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <x-stark-search
                    name="search"
                    wire:model.live.debounce.150ms="search"
                    placeholder="Buscar código o descripción (ej. I10X, hipertensión, 890201, losartán)"
                    ariaLabel="Buscar en catálogos CIE, CUPS y CUM"
                />
            </div>

            <div class="flex flex-col gap-2">
                <x-stark-select name="diagnosisSystem" wire:model.live="diagnosisSystem" aria-label="Filtrar sistema diagnóstico">
                    <option value="all">CIE-10 y CIE-11</option>
                    <option value="cie10">Solo CIE-10</option>
                    <option value="cie11">Solo CIE-11</option>
                </x-stark-select>
            </div>
        </div>
    </x-stark-card>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-stark-card contentClass="p-0">
            <x-slot:header>
                <div class="flex items-center justify-between">
                    <span class="font-display text-sm font-bold">Diagnósticos CIE-10 / CIE-11</span>
                    <span class="font-mono text-xs tabular-nums text-stark-border">{{ $this->diagnoses->count() }} resultados</span>
                </div>
            </x-slot:header>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Sistema</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Código</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Descripción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-stark-border">
                        @forelse ($this->diagnoses as $diagnosis)
                            <tr wire:key="diag-{{ $diagnosis->id }}" class="transition-colors hover:bg-stark-surface2/60">
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$diagnosis->system === \App\Enums\DiagnosisSystem::Cie11 ? 'alt' : 'neutral'">
                                        {{ $diagnosis->system->label() }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-2.5 font-mono text-xs font-bold tabular-nums text-stark-dark">{{ $diagnosis->code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $diagnosis->description }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-6 text-center text-sm text-stark-muted">
                                    Sin diagnósticos coincidentes.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>

        <x-stark-card contentClass="p-0">
            <x-slot:header>
                <div class="flex items-center justify-between">
                    <span class="font-display text-sm font-bold">Procedimientos CUPS</span>
                    <span class="font-mono text-xs tabular-nums text-stark-border">{{ $this->procedures->count() }} resultados</span>
                </div>
            </x-slot:header>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Código</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Descripción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-stark-border">
                        @forelse ($this->procedures as $procedure)
                            <tr wire:key="cups-{{ $procedure->id }}" class="transition-colors hover:bg-stark-surface2/60">
                                <td class="px-4 py-2.5 font-mono text-xs font-bold tabular-nums text-stark-dark">{{ $procedure->code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $procedure->description }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="px-4 py-6 text-center text-sm text-stark-muted">
                                    Sin procedimientos CUPS coincidentes.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>
    </div>

    <x-stark-card contentClass="p-0">
        <x-slot:header>
            <div class="flex items-center justify-between">
                <span class="font-display text-sm font-bold">Medicamentos (CUM / IUM / DCI)</span>
                <span class="font-mono text-xs tabular-nums text-stark-border">{{ $this->medications->count() }} resultados</span>
            </div>
        </x-slot:header>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">CUM / IUM</th>
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Principio activo (DCI)</th>
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Concentración / Forma</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->medications as $medication)
                        <tr wire:key="med-{{ $medication->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-2.5 font-mono text-xs tabular-nums">
                                <p class="font-bold text-stark-dark">{{ $medication->cum_code }}</p>
                                @if ($medication->ium_code)
                                    <p class="text-[11px] text-stark-muted">IUM {{ $medication->ium_code }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-xs font-medium text-stark-text">
                                {{ $medication->dci_name }}
                                @if ($medication->product_name)
                                    <p class="text-[11px] font-normal text-stark-muted">{{ $medication->product_name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-xs text-stark-muted">
                                {{ $medication->concentration ?? 'N/D' }}
                                @if ($medication->pharmaceutical_form)
                                    · {{ $medication->pharmaceutical_form }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-6 text-center text-sm text-stark-muted">
                                Sin medicamentos coincidentes.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
