@php
    $canManageCatalogs = (bool) auth()->user()?->can(\App\Enums\ClinicPermission::TenantSettingsManage->value);
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Catálogos CIE, CUPS y CUM</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Consulta rápida de diagnósticos CIE-10, CIE-11, procedimientos CUPS y medicamentos CUM / IUM / DCI (Res. 948 de 2026)
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-status-badge variant="info">SISPRO / OMS</x-status-badge>
            @if ($canManageCatalogs)
                <x-stark-button
                    type="button"
                    variant="brand"
                    size="sm"
                    wire:click="$toggle('showCreateForm')"
                    data-test="toggle-catalog-form"
                >
                    <flux:icon.plus class="size-4" />
                    {{ $showCreateForm ? 'Cerrar formulario' : 'Agregar código' }}
                </x-stark-button>
            @endif
        </div>
    </div>

    @if ($showCreateForm && $canManageCatalogs)
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Registrar o actualizar código normativo (CIE-10 / CIE-11 / CUPS / CUM)</span>
            </x-slot:header>

            <form wire:submit="saveCatalogEntry" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-stark-select name="entryType" wire:model.live="entryType" label="Catálogo" required>
                    <option value="cie10">CIE-10</option>
                    <option value="cie11">CIE-11</option>
                    <option value="cups">CUPS</option>
                    <option value="medication">Medicamento CUM / IUM / DCI</option>
                </x-stark-select>
                <x-stark-input
                    name="newCode"
                    wire:model="newCode"
                    :label="$entryType === 'medication' ? 'Código CUM' : 'Código'"
                    :placeholder="$entryType === 'medication' ? 'Ej. 19934561-01' : 'Ej. I10X / BA00 / 890201'"
                    required
                />
                <x-stark-input
                    name="newCategory"
                    wire:model="newCategory"
                    :label="$entryType === 'medication' ? 'Unidad (ej. TAB, CAP)' : 'Capítulo o grupo (opcional)'"
                    :placeholder="$entryType === 'medication' ? 'TAB / CAP / INH' : '01 / Sistema circulatorio'"
                />

                @if ($entryType === 'medication')
                    <x-stark-input name="newIumCode" wire:model="newIumCode" label="Código IUM (opcional)" placeholder="1C10000101" />
                    <x-stark-input name="newConcentration" wire:model="newConcentration" label="Concentración" placeholder="50 mg" />
                    <x-stark-input name="newPharmaceuticalForm" wire:model="newPharmaceuticalForm" label="Forma farmacéutica" placeholder="Tableta recubierta" />
                @endif

                <div class="sm:col-span-2 lg:col-span-4">
                    <x-stark-input
                        name="newDescription"
                        wire:model="newDescription"
                        :label="$entryType === 'medication' ? 'Nombre DCI / principio activo' : 'Descripción oficial'"
                        :placeholder="$entryType === 'medication' ? 'Ej. Losartán potásico' : 'Descripción normativa del diagnóstico o procedimiento'"
                        required
                    />
                </div>
                <div class="flex justify-end gap-2 sm:col-span-2 lg:col-span-4">
                    <x-stark-button type="button" variant="white" size="sm" wire:click="$set('showCreateForm', false)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-catalog-entry">
                        Guardar código
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif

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

                @if ($canManageCatalogs)
                    <label class="flex items-center gap-2 text-xs font-medium text-stark-text">
                        <input
                            type="checkbox"
                            wire:model.live="showInactive"
                            data-test="catalog-show-inactive"
                            class="size-4 rounded-xs border-2 border-stark-dark text-stark-brand focus-visible:ring-2 focus-visible:ring-stark-dark"
                        />
                        Mostrar inactivos
                    </label>
                @endif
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
                            @if ($canManageCatalogs)
                                <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                            @endif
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
                                @if ($canManageCatalogs)
                                    <td class="px-4 py-2.5 text-right">
                                        <x-stark-button
                                            type="button"
                                            size="sm"
                                            :variant="$diagnosis->is_active ? 'white' : 'danger'"
                                            wire:click="toggleActive('diagnosis', {{ $diagnosis->id }})"
                                            data-test="toggle-diag-{{ $diagnosis->id }}"
                                        >
                                            {{ $diagnosis->is_active ? 'Activo' : 'Inactivo' }}
                                        </x-stark-button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManageCatalogs ? 4 : 3 }}" class="px-4 py-6 text-center text-sm text-stark-muted">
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
                            @if ($canManageCatalogs)
                                <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-stark-border">
                        @forelse ($this->procedures as $procedure)
                            <tr wire:key="cups-{{ $procedure->id }}" class="transition-colors hover:bg-stark-surface2/60">
                                <td class="px-4 py-2.5 font-mono text-xs font-bold tabular-nums text-stark-dark">{{ $procedure->code }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $procedure->description }}</td>
                                @if ($canManageCatalogs)
                                    <td class="px-4 py-2.5 text-right">
                                        <x-stark-button
                                            type="button"
                                            size="sm"
                                            :variant="$procedure->is_active ? 'white' : 'danger'"
                                            wire:click="toggleActive('cups', {{ $procedure->id }})"
                                            data-test="toggle-cups-{{ $procedure->id }}"
                                        >
                                            {{ $procedure->is_active ? 'Activo' : 'Inactivo' }}
                                        </x-stark-button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManageCatalogs ? 3 : 2 }}" class="px-4 py-6 text-center text-sm text-stark-muted">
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
                        @if ($canManageCatalogs)
                            <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        @endif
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
                            <td class="px-4 py-2.5 text-xs font-medium text-stark-text">{{ $medication->dci_name }}</td>
                            <td class="px-4 py-2.5 text-xs text-stark-muted">
                                {{ $medication->concentration ?? 'N/D' }}
                                @if ($medication->pharmaceutical_form)
                                    · {{ $medication->pharmaceutical_form }}
                                @endif
                            </td>
                            @if ($canManageCatalogs)
                                <td class="px-4 py-2.5 text-right">
                                    <x-stark-button
                                        type="button"
                                        size="sm"
                                        :variant="$medication->is_active ? 'white' : 'danger'"
                                        wire:click="toggleActive('medication', {{ $medication->id }})"
                                        data-test="toggle-med-{{ $medication->id }}"
                                    >
                                        {{ $medication->is_active ? 'Activo' : 'Inactivo' }}
                                    </x-stark-button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManageCatalogs ? 4 : 3 }}" class="px-4 py-6 text-center text-sm text-stark-muted">
                                Sin medicamentos coincidentes.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
