<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Pacientes</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Registro protegido bajo Ley 1581 de 2012 y lectura rápida de cédula colombiana
            </p>
        </div>

        @can('create', \App\Models\Patient::class)
            <x-stark-button
                variant="brand"
                wire:click="$toggle('showCreateForm')"
                data-test="toggle-create-patient"
            >
                <flux:icon.plus class="size-4" />
                {{ $showCreateForm ? 'Cerrar formulario' : 'Registrar paciente' }}
            </x-stark-button>
        @endcan
    </div>

    <x-stark-validation-summary />

    @can('viewAny', \App\Models\Patient::class)
        <x-stark-card contentClass="p-4">
            <form wire:submit="interpretScan" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <x-stark-input
                        name="scanPayload"
                        wire:model="scanPayload"
                        label="Lectura rápida de cédula (PDF417 / QR)"
                        placeholder="Escanee o pegue la trama de la cédula colombiana"
                        hint="Autocompleta documento, nombres, fecha de nacimiento y sexo biológico"
                    />
                </div>
                <x-stark-button type="submit" variant="dark" data-test="interpret-id-scan">
                    <flux:icon.qr-code class="size-4" />
                    Interpretar cédula
                </x-stark-button>
            </form>

            @if ($scanError)
                <p class="mt-2 text-xs font-semibold text-stark-danger">{{ $scanError }}</p>
            @endif
        </x-stark-card>
    @endcan

    @if ($showCreateForm)
        @can('create', \App\Models\Patient::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">{{ $editingPatientId ? 'Actualizar paciente' : 'Nuevo paciente en la sede' }}</span>
                        <x-status-badge variant="info">PHI cifrada</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="registerPatient" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-stark-select name="document_type" wire:model="document_type" label="Tipo de documento" required>
                        @foreach ($this->documentTypes as $type)
                            <option value="{{ $type->value }}">{{ $type->value }} - {{ $type->label() }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input
                        name="document_number"
                        wire:model="document_number"
                        label="Número de documento"
                        placeholder="1098765432"
                        required
                    />

                    <x-stark-input
                        name="birth_date"
                        type="date"
                        wire:model="birth_date"
                        label="Fecha de nacimiento"
                        required
                    />

                    <x-stark-input
                        name="first_name"
                        wire:model="first_name"
                        label="Nombres"
                        placeholder="María Fernanda"
                        required
                    />

                    <x-stark-input
                        name="last_name"
                        wire:model="last_name"
                        label="Apellidos"
                        placeholder="Gómez López"
                        required
                    />

                    <x-stark-select name="biological_sex" wire:model="biological_sex" label="Sexo biológico" required>
                        @foreach ($this->biologicalSexes as $sex)
                            <option value="{{ $sex->value }}">{{ $sex->label() }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input
                        name="phone"
                        wire:model="phone"
                        label="Teléfono"
                        placeholder="3105550199"
                    />

                    <x-stark-input
                        name="email"
                        type="email"
                        wire:model="email"
                        label="Correo electrónico"
                        placeholder="paciente@ejemplo.co"
                    />

                    <x-stark-select name="affiliation_regime" wire:model="affiliation_regime" label="Régimen de afiliación">
                        @foreach ($this->affiliationRegimes as $regime)
                            <option value="{{ $regime->value }}">{{ $regime->label() }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input
                        name="eps_code"
                        wire:model="eps_code"
                        label="Código EPS (opcional)"
                        placeholder="EPS010"
                    />

                    <x-stark-input
                        name="vida_code"
                        wire:model="vida_code"
                        label="Código VIDA (IHCE / RIPS 2026)"
                        placeholder="VIDA-CO-2026-0001"
                    />

                    <x-stark-input
                        name="municipality_code"
                        wire:model="municipality_code"
                        label="Municipio DANE de residencia"
                        placeholder="76001"
                    />

                    <x-stark-select name="zone_code" wire:model="zone_code" label="Zona territorial">
                        <option value="02">02 · Urbana</option>
                        <option value="01">01 · Rural</option>
                    </x-stark-select>

                    <x-stark-select name="residence_country_code" wire:model="residence_country_code" label="País de residencia" required>
                        @foreach (\App\Support\Rips\RipsReference::options('countries') as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="origin_country_code" wire:model="origin_country_code" label="País de origen">
                        <option value="">Colombia si el documento es CC, TI, RC o CN</option>
                        @foreach (\App\Support\Rips\RipsReference::options('countries') as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input
                        name="address"
                        wire:model="address"
                        label="Dirección de residencia (cifrada)"
                        placeholder="Cra 10 # 20-30"
                    />

                    <div class="sm:col-span-2">
                        <x-stark-input
                            name="allergies"
                            wire:model="allergies"
                            label="Alergias conocidas (alerta clínica)"
                            placeholder="Ej. Penicilina, AINES (dejar vacío si no refiere)"
                        />
                    </div>

                    @if (! $editingPatientId)
                        <div class="sm:col-span-2 lg:col-span-3">
                            <label for="habeas-data-accepted" class="flex items-start gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-sm text-stark-text">
                                <input
                                    id="habeas-data-accepted"
                                    type="checkbox"
                                    wire:model="habeas_data_accepted"
                                    class="mt-0.5 size-4 rounded-xs border-2 border-stark-dark text-stark-brand focus-visible:ring-2 focus-visible:ring-stark-dark"
                                />
                                <span>
                                    Confirmo que el titular autorizó el tratamiento de datos personales y de salud conforme a la Ley 1581 de 2012.
                                </span>
                            </label>
                            @error('habeas_data_accepted')
                                <p class="mt-1.5 text-xs font-medium text-stark-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-3 sm:col-span-2 lg:col-span-3">
                        <x-stark-button type="button" variant="white" wire:click="cancelForm">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-create-patient">
                            {{ $editingPatientId ? 'Actualizar paciente' : 'Guardar paciente' }}
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    <x-stark-card contentClass="p-0">
        <div class="flex flex-col gap-3 border-b-2 border-stark-dark bg-stark-surface2 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="w-full max-w-md">
                <x-stark-search
                    name="searchDocument"
                    wire:model.live.debounce.200ms="searchDocument"
                    placeholder="Buscar por documento o nombre del paciente"
                    ariaLabel="Buscar paciente por documento o nombre"
                />
            </div>

            <span class="font-mono text-xs font-semibold tabular-nums text-stark-muted">
                {{ $this->patients->count() }} registros visibles
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Documento</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Paciente</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Edad / Sexo</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Régimen / EPS</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Alertas</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->patients as $patient)
                        <tr wire:key="patient-{{ $patient->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3 font-mono text-xs font-semibold tabular-nums text-stark-dark">
                                {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }}
                            </td>
                            <td class="px-4 py-3 font-medium text-stark-text">
                                {{ $patient->full_name_encrypted }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-muted">
                                <p>{{ $patient->age() }} años / {{ $patient->biological_sex->value }}</p>
                                <p class="text-[11px]">Nac: {{ $patient->birth_date->format('Y-m-d') }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-stark-muted">
                                {{ $patient->affiliation_regime?->label() ?? 'Sin régimen' }}
                                @if ($patient->eps_code)
                                    <span class="font-mono text-stark-text">({{ $patient->eps_code }})</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if (filled($patient->allergies_encrypted))
                                    <x-status-badge variant="danger">Alergia registrada</x-status-badge>
                                @else
                                    <x-status-badge variant="success">Sin alergias</x-status-badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('update', $patient)
                                    <x-stark-button
                                        variant="white"
                                        size="sm"
                                        wire:click="startEdit({{ $patient->id }})"
                                        data-test="edit-patient-{{ $patient->id }}"
                                    >
                                        Editar
                                    </x-stark-button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay pacientes registrados para los criterios consultados en esta sede.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
