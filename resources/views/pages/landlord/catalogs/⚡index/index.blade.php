@php
    $totals = $this->totals;
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Catálogos normativos globales
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Fuente única compartida por todas las clínicas: CIE-10, CIE-11, CUPS y Medicamentos CUM / IUM / DCI
            </p>
        </div>

        @can('create', \App\Models\Tenant::class)
            <x-stark-button type="button" variant="brand" size="sm" wire:click="$toggle('showImportForm')" data-test="toggle-landlord-catalog-import">
                <flux:icon.arrow-up-tray class="size-4" />
                {{ $showImportForm ? 'Cerrar importador' : 'Importar CSV / JSON' }}
            </x-stark-button>
        @endcan
    </div>

    <x-stark-validation-summary />

    @if ($showImportForm)
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Importación masiva idempotente (CSV o JSON)</span>
            </x-slot:header>

            <form wire:submit="runImport" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-stark-select name="importCatalog" wire:model="importCatalog" label="Catálogo destino" required>
                        <option value="cie10">Diagnósticos CIE-10</option>
                        <option value="cie11">Diagnósticos CIE-11</option>
                        <option value="cups">Procedimientos CUPS</option>
                        <option value="medication">Medicamentos CUM / IUM / DCI</option>
                    </x-stark-select>

                    <x-stark-select name="importFormat" wire:model="importFormat" label="Formato" required>
                        <option value="csv">CSV (con encabezados code,description,...)</option>
                        <option value="json">JSON (arreglo de objetos)</option>
                    </x-stark-select>
                </div>

                <div>
                    <label for="importPayload" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                        Contenido a importar
                    </label>
                    <textarea
                        id="importPayload"
                        rows="5"
                        wire:model="importPayload"
                        required
                        placeholder="code,description,chapter&#10;I10X,Hipertensión esencial,Sistema circulatorio"
                        class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 font-mono text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                    ></textarea>
                </div>

                <div class="flex justify-end gap-2">
                    <x-stark-button type="button" variant="white" size="sm" wire:click="$set('showImportForm', false)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-landlord-catalog-import">
                        Ejecutar importación
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif

    <div class="flex flex-wrap gap-2">
        @foreach ([
            'cie10' => 'CIE-10 ('.$totals['cie10'].')',
            'cie11' => 'CIE-11 ('.$totals['cie11'].')',
            'cups' => 'CUPS ('.$totals['cups'].')',
            'medication' => 'Medicamentos CUM ('.$totals['medication'].')',
        ] as $catKey => $catLabel)
            <x-stark-button
                type="button"
                size="sm"
                :variant="$activeCatalog === $catKey ? 'brand' : 'white'"
                wire:click="$set('activeCatalog', '{{ $catKey }}')"
            >
                {{ $catLabel }}
            </x-stark-button>
        @endforeach
    </div>

    <x-stark-card contentClass="p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-64 flex-1">
                <x-stark-search
                    name="search"
                    wire:model.live.debounce.150ms="search"
                    placeholder="Buscar código o descripción..."
                    ariaLabel="Buscar en catálogo normativo global"
                />
            </div>

            <label for="landlord_cat_inactive" class="flex items-center gap-2 text-xs font-medium text-stark-text">
                <input id="landlord_cat_inactive" type="checkbox" wire:model.live="showInactive" class="size-4 accent-stark-brand" />
                Mostrar inactivos
            </label>
        </div>
    </x-stark-card>

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Código</th>
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Descripción / DCI</th>
                        <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stark-border">
                    @if ($activeCatalog === 'cups')
                        @forelse ($this->procedures as $proc)
                            <tr wire:key="l-cups-{{ $proc->id }}">
                                <td class="px-4 py-2.5 font-mono text-xs font-bold text-stark-dark">{{ $proc->code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $proc->description }}</td>
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$proc->is_active ? 'success' : 'neutral'">{{ $proc->is_active ? 'Activo' : 'Inactivo' }}</x-status-badge>
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    @can('create', \App\Models\Tenant::class)
                                        <x-stark-button type="button" size="sm" variant="white" wire:click="toggleActive('cups', {{ $proc->id }})">
                                            {{ $proc->is_active ? 'Inactivar' : 'Activar' }}
                                        </x-stark-button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-xs text-stark-muted">Sin registros CUPS.</td></tr>
                        @endforelse
                    @elseif ($activeCatalog === 'medication')
                        @forelse ($this->medications as $med)
                            <tr wire:key="l-med-{{ $med->id }}">
                                <td class="px-4 py-2.5 font-mono text-xs font-bold text-stark-dark">{{ $med->cum_code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">
                                    {{ $med->dci_name }}
                                    @if ($med->concentration)
                                        · {{ $med->concentration }}
                                    @endif
                                </td>
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$med->is_active ? 'success' : 'neutral'">{{ $med->is_active ? 'Activo' : 'Inactivo' }}</x-status-badge>
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    @can('create', \App\Models\Tenant::class)
                                        <x-stark-button type="button" size="sm" variant="white" wire:click="toggleActive('medication', {{ $med->id }})">
                                            {{ $med->is_active ? 'Inactivar' : 'Activar' }}
                                        </x-stark-button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-xs text-stark-muted">Sin medicamentos CUM.</td></tr>
                        @endforelse
                    @else
                        @forelse ($this->diagnoses as $dx)
                            <tr wire:key="l-dx-{{ $dx->id }}">
                                <td class="px-4 py-2.5 font-mono text-xs font-bold text-stark-dark">{{ $dx->code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $dx->description }}</td>
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$dx->is_active ? 'success' : 'neutral'">{{ $dx->is_active ? 'Activo' : 'Inactivo' }}</x-status-badge>
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    @can('create', \App\Models\Tenant::class)
                                        <x-stark-button type="button" size="sm" variant="white" wire:click="toggleActive('diagnosis', {{ $dx->id }})">
                                            {{ $dx->is_active ? 'Inactivar' : 'Activar' }}
                                        </x-stark-button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-xs text-stark-muted">Sin diagnósticos coincidentes.</td></tr>
                        @endforelse
                    @endif
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
