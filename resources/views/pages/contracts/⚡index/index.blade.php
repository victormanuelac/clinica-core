<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Contratos y CUCON</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Convenios con EPS, aseguradoras y modalidad particular vigentes para FEV-RIPS
            </p>
        </div>

        <x-stark-button variant="brand" wire:click="startCreate" data-test="start-create-contract">
            <flux:icon.plus class="size-4" />
            Nuevo contrato
        </x-stark-button>
    </div>

    <x-stark-validation-summary />

    @if ($showForm)
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">
                    {{ $editingId !== null ? 'Editar convenio pagador' : 'Registrar convenio pagador' }}
                </span>
            </x-slot:header>

            <form wire:submit="saveContract" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-stark-input name="payer_name" wire:model="payer_name" label="Entidad pagadora" placeholder="EPS Sura" required />
                <x-stark-input name="payer_nit" wire:model="payer_nit" label="NIT pagador" placeholder="800088702-2" required />
                <x-stark-input name="payer_code_eps" wire:model="payer_code_eps" label="Código EPS" placeholder="EPS010" />
                <x-stark-input name="cucon_code" wire:model="cucon_code" label="Código CUCON (SIIFA)" placeholder="CUCON-SIIFA-2026-00491" :required="$payment_modality !== 'particular'" />

                <x-stark-select name="payment_modality" wire:model.live="payment_modality" label="Modalidad de pago" required>
                    @foreach ($this->modalities as $modality)
                        <option value="{{ $modality->value }}">{{ $modality->label() }}</option>
                    @endforeach
                </x-stark-select>

                <x-stark-input name="valid_from" type="date" wire:model="valid_from" label="Vigente desde" required />
                <x-stark-input name="valid_until" type="date" wire:model="valid_until" label="Vigente hasta (opcional)" />

                <label class="flex items-center gap-2 self-end pb-2 text-xs font-medium text-stark-text">
                    <input
                        type="checkbox"
                        wire:model="is_active"
                        data-test="contract-is-active"
                        class="size-4 rounded-xs border-2 border-stark-dark text-stark-brand focus-visible:ring-2 focus-visible:ring-stark-dark"
                    />
                    Contrato activo para facturación RIPS
                </label>

                <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-3">
                    <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" data-test="submit-save-contract">
                        Guardar contrato
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">CUCON</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Pagador / NIT</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Modalidad</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Vigencia</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->contracts as $contract)
                        <tr wire:key="contract-{{ $contract->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3 font-mono text-xs font-semibold tabular-nums text-stark-dark">
                                {{ $contract->cucon_code }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-stark-text">{{ $contract->payer_name }}</p>
                                <p class="font-mono text-xs tabular-nums text-stark-muted">
                                    {{ $contract->payer_nit }}
                                    @if ($contract->payer_code_eps)
                                        · EPS {{ $contract->payer_code_eps }}
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs text-stark-text">
                                {{ $contract->payment_modality->label() }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-muted">
                                {{ $contract->valid_from->toDateString() }} / {{ $contract->valid_until?->toDateString() ?? 'Indefinida' }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($contract->isValidOn())
                                    <x-status-badge variant="success">Vigente</x-status-badge>
                                @else
                                    <x-status-badge variant="danger">Vencido o inactivo</x-status-badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <x-stark-button
                                        variant="secondary"
                                        size="sm"
                                        wire:click="openTariffs({{ $contract->id }})"
                                        data-test="open-tariffs-{{ $contract->id }}"
                                    >
                                        Tarifas CUPS ({{ $contract->tariffs_count ?? 0 }})
                                    </x-stark-button>
                                    <x-stark-button
                                        variant="white"
                                        size="sm"
                                        wire:click="startEdit({{ $contract->id }})"
                                        data-test="edit-contract-{{ $contract->id }}"
                                    >
                                        Editar
                                    </x-stark-button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay contratos pagadores registrados en esta clínica.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>

    @if ($this->selectedTariffContract)
        <x-stark-card>
            <x-slot:header>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-display text-sm font-bold">
                        Tarifas CUPS · {{ $this->selectedTariffContract->payer_name }} ({{ $this->selectedTariffContract->cucon_code }})
                    </span>
                    <x-stark-button type="button" variant="white" size="sm" wire:click="closeTariffs">
                        Cerrar panel
                    </x-stark-button>
                </div>
            </x-slot:header>

            <div class="space-y-4">
                @can('update', $this->selectedTariffContract)
                    <form wire:submit="saveTariff" class="grid gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 sm:grid-cols-4">
                        <x-stark-input name="tariff_cups_code" wire:model="tariff_cups_code" label="Código CUPS" placeholder="890201" required />
                        <x-stark-select name="tariff_scheme" wire:model="tariff_scheme" label="Manual tarifario" required>
                            <option value="soat">SOAT</option>
                            <option value="iss">ISS</option>
                            <option value="convenio">Convenio pactado</option>
                            <option value="particular">Particular</option>
                        </x-stark-select>
                        <x-stark-input name="tariff_unit_value" type="number" min="0" step="100" wire:model="tariff_unit_value" label="Valor unitario (COP)" placeholder="95000" required />
                        <div class="flex items-end">
                            <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-save-tariff">
                                Guardar tarifa
                            </x-stark-button>
                        </div>
                    </form>
                @endcan

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                                <th class="px-4 py-2 font-display text-xs font-bold uppercase tracking-wider">CUPS</th>
                                <th class="px-4 py-2 font-display text-xs font-bold uppercase tracking-wider">Esquema</th>
                                <th class="px-4 py-2 font-display text-xs font-bold uppercase tracking-wider text-right">Valor (COP)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stark-border">
                            @forelse ($this->contractTariffs as $tariff)
                                <tr wire:key="tariff-{{ $tariff->id }}">
                                    <td class="px-4 py-2 font-mono text-xs font-bold tabular-nums text-stark-dark">{{ $tariff->cups_code }}</td>
                                    <td class="px-4 py-2 text-xs uppercase text-stark-text">{{ $tariff->tariff_scheme }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-xs font-semibold tabular-nums text-stark-dark">
                                        $ {{ number_format((float) $tariff->unit_value, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-4 text-center text-xs text-stark-muted">
                                        Sin tarifas CUPS configuradas aún para este convenio.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </x-stark-card>
    @endif
</section>
