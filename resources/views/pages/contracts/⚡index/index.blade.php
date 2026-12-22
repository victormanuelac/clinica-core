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
                <span class="font-display text-sm font-bold">Registrar convenio pagador</span>
            </x-slot:header>

            <form wire:submit="saveContract" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-stark-input name="payer_name" wire:model="payer_name" label="Entidad pagadora" placeholder="EPS Sura" required />
                <x-stark-input name="payer_nit" wire:model="payer_nit" label="NIT pagador" placeholder="800088702-2" required />
                <x-stark-input name="payer_code_eps" wire:model="payer_code_eps" label="Código EPS" placeholder="EPS010" />
                <x-stark-input name="cucon_code" wire:model="cucon_code" label="Código CUCON (SIIFA)" placeholder="CUCON-SIIFA-2026-00491" required />

                <x-stark-select name="payment_modality" wire:model="payment_modality" label="Modalidad de pago" required>
                    @foreach ($this->modalities as $modality)
                        <option value="{{ $modality->value }}">{{ $modality->label() }}</option>
                    @endforeach
                </x-stark-select>

                <x-stark-input name="valid_from" type="date" wire:model="valid_from" label="Vigente desde" required />
                <x-stark-input name="valid_until" type="date" wire:model="valid_until" label="Vigente hasta (opcional)" />

                <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-2">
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
                                <p class="font-mono text-xs tabular-nums text-stark-muted">{{ $contract->payer_nit }}</p>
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
                                <x-stark-button
                                    variant="white"
                                    size="sm"
                                    wire:click="startEdit({{ $contract->id }})"
                                    data-test="edit-contract-{{ $contract->id }}"
                                >
                                    Editar
                                </x-stark-button>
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
</section>
