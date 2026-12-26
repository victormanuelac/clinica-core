<section
    class="flex w-full flex-col gap-6"
    @can('update', $encounter)
        wire:poll.15s="autosave"
    @endcan
>
    @php
        $patient = $encounter->patient;
        $hasAllergies = $patient !== null && is_string($patient->allergies_encrypted) && trim($patient->allergies_encrypted) !== '';
        $isLocked = auth()->user()?->cannot('update', $encounter) ?? true;
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                {{-- unslop-anything-ignore heavy-weight --}}
                <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                    Historia Clínica · {{ $encounter->encounter_number }}
                </h1>
                <x-status-badge :variant="$encounter->status->badgeVariant()">
                    {{ $encounter->status->label() }}
                </x-status-badge>
            </div>
            <p class="mt-1 text-sm text-stark-muted">
                {{ $encounter->professional?->user?->name ?? 'Profesional' }} ({{ $encounter->professional?->specialty }})
                <span class="mx-1 text-stark-border">·</span>
                <span class="font-mono text-xs tabular-nums">{{ $lastAutosavedLabel }}</span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if ($patient)
                <x-stark-button :href="route('hce.overview', ['patient' => $patient])" wire:navigate variant="white">
                    Historia general
                </x-stark-button>
            @endif

            <x-stark-button :href="route('hce.index')" wire:navigate variant="white">
                Volver al listado
            </x-stark-button>

            @can('update', $encounter)
                <x-stark-button
                    type="button"
                    variant="secondary"
                    wire:click="saveManual"
                    wire:loading.attr="disabled"
                    wire:target="saveManual,closeAndSign"
                    data-test="save-hce-manual"
                >
                    <flux:icon.check class="size-4" />
                    <span wire:loading.remove wire:target="saveManual">Guardar borrador</span>
                    <span wire:loading wire:target="saveManual">Guardando...</span>
                </x-stark-button>
            @endcan

            @can('sign', $encounter)
                <x-stark-button
                    type="button"
                    variant="brand"
                    wire:click="closeAndSign"
                    wire:loading.attr="disabled"
                    wire:target="saveManual,closeAndSign"
                    data-test="close-sign-hce"
                >
                    <flux:icon.lock-closed class="size-4" />
                    <span wire:loading.remove wire:target="closeAndSign">Firmar y cerrar atención</span>
                    <span wire:loading wire:target="closeAndSign">Firmando...</span>
                </x-stark-button>
            @endcan

            @can('addAddendum', $encounter)
                <x-stark-button
                    type="button"
                    variant="dark"
                    wire:click="$toggle('showAddendumForm')"
                    data-test="toggle-addendum-form"
                >
                    <flux:icon.document-plus class="size-4" />
                    {{ $showAddendumForm ? 'Cerrar nota aclaratoria' : 'Nota aclaratoria' }}
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    @if ($draftSavedMessage !== '' && ! $isLocked)
        <div role="status" class="rounded-[6px] border-2 border-stark-success bg-stark-success-bg px-4 py-3 text-xs font-semibold text-stark-success">
            {{ $draftSavedMessage }}
        </div>
    @endif

    @if ($isLocked && ! $encounter->isClosed())
        <div role="status" class="rounded-[6px] border-2 border-stark-border bg-stark-surface2 px-4 py-3 text-xs font-semibold text-stark-text" data-test="hce-read-only">
            Solo lectura: únicamente {{ $encounter->professional?->user?->name ?? 'el profesional responsable' }} puede editar y firmar esta atención.
        </div>
    @endif

    @if ($isLocked && $encounter->integrity_hash_sha256)
        <div role="status" class="rounded-[6px] border-2 border-stark-success bg-stark-success-bg px-4 py-3 text-xs text-stark-success">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-display font-bold">
                    Historia clínica firmada e inmutable (Res. 1995/1999) · {{ $encounter->closed_at?->setTimezone($this->displayTimezone())->format('Y-m-d H:i:s') }}
                </p>
                <span class="font-mono text-[11px] break-all">SHA-256: {{ $encounter->integrity_hash_sha256 }}</span>
            </div>
        </div>
    @endif

    @if ($showAddendumForm && $isLocked)
        @can('addAddendum', $encounter)
            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Nueva nota aclaratoria posterior al cierre</span>
                </x-slot:header>

                <form wire:submit="submitAddendum" class="space-y-3">
                    <x-stark-input
                        name="addendumReason"
                        wire:model="addendumReason"
                        label="Motivo de la aclaración"
                        placeholder="Ej. Precisión en posología o resultado adicional"
                        required
                    />
                    <div>
                        <label for="addendumText" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            Contenido de la nota aclaratoria
                        </label>
                        <textarea
                            id="addendumText"
                            rows="3"
                            wire:model="addendumText"
                            required
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-sm text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>
                    <div class="flex justify-end gap-3">
                        <x-stark-button type="button" variant="white" wire:click="$set('showAddendumForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-addendum">
                            Registrar nota aclaratoria
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    <div class="grid gap-6 xl:grid-cols-12">
        {{-- Columna 1: Contexto del paciente en 15 segundos --}}
        <div class="space-y-4 xl:col-span-3">
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">1 · Contexto del paciente</span>
                        @if ($patient)
                            <span class="font-mono text-xs tabular-nums text-stark-border">
                                {{ $patient->birth_date->age }} años · {{ $patient->biological_sex->value }}
                            </span>
                        @endif
                    </div>
                </x-slot:header>

                <div class="space-y-4 text-sm">
                    <div
                        role="alert"
                        class="rounded-[6px] border-2 px-3 py-2.5 text-xs font-semibold {{ $hasAllergies ? 'border-stark-danger bg-stark-danger-bg text-stark-danger' : 'border-stark-border bg-stark-surface2 text-stark-muted' }}"
                    >
                        <div class="flex items-start gap-2">
                            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0" />
                            <div>
                                @if ($hasAllergies)
                                    <p class="font-display font-bold">Alerta de alergias</p>
                                    <p class="mt-0.5">{{ $patient->allergies_encrypted }}</p>
                                @else
                                    <p class="font-display font-bold">Alergias</p>
                                    <p class="mt-0.5">Sin alergias conocidas registradas.</p>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if ($patient)
                        <div class="space-y-1 border-b-2 border-stark-border pb-3">
                            <p class="font-display text-base font-bold text-stark-dark">{{ $patient->full_name_encrypted }}</p>
                            <p class="font-mono text-xs tabular-nums text-stark-muted">
                                {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }}
                                · F. nac. {{ $patient->birth_date->format('Y-m-d') }}
                            </p>
                            <p class="text-xs text-stark-muted">
                                {{ $patient->affiliation_regime?->label() ?? 'Sin régimen' }}
                                · EPS: {{ $patient->eps_code ?? 'Particular / Sin asignar' }}
                                @if ($patient->vida_code)
                                    · VIDA {{ $patient->vida_code }}
                                @endif
                            </p>
                        </div>
                    @endif

                    <div>
                        <label for="personal_history" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            Antecedentes relevantes
                        </label>
                        <textarea
                            id="personal_history"
                            rows="3"
                            wire:model.blur="personal_history"
                            @disabled($isLocked)
                            placeholder="Patológicos, quirúrgicos, familiares..."
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>

                    <div>
                        <label for="active_medications" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            Medicación activa
                        </label>
                        <textarea
                            id="active_medications"
                            rows="2"
                            wire:model.blur="active_medications"
                            @disabled($isLocked)
                            placeholder="Fármacos crónicos actuales..."
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>

                    <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                        <p class="font-display font-bold text-stark-dark">Última atención previa</p>
                        @if ($this->previousEncounter)
                            <p class="mt-1 font-mono text-xs tabular-nums text-stark-muted">
                                {{ $this->previousEncounter->encounter_number }} · {{ $this->previousEncounter->opened_at->setTimezone($this->displayTimezone())->format('Y-m-d') }}
                            </p>
                            <p class="mt-1 text-stark-text">
                                {{ $this->previousEncounter->evolution?->analysis_encrypted ?? 'Sin nota de análisis previa.' }}
                            </p>
                        @else
                            <p class="mt-1 text-stark-muted">Primera atención registrada en la clínica.</p>
                        @endif
                    </div>
                </div>
            </x-stark-card>
        </div>

        {{-- Columna 2: Acción Clínica SOAP, Signos Vitales + IMC y Diagnósticos CIE-10/11 --}}
        <div class="space-y-4 xl:col-span-5">
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">2 · Signos vitales y evolución SOAP</span>
                        <x-status-badge variant="info">{{ $encounter->encounter_type->label() }}</x-status-badge>
                    </div>
                </x-slot:header>

                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 sm:grid-cols-4">
                        <x-stark-input name="systolic_bp" type="number" wire:model.live.debounce.300ms="systolic_bp" label="PAS (mmHg)" :disabled="$isLocked" />
                        <x-stark-input name="diastolic_bp" type="number" wire:model.live.debounce.300ms="diastolic_bp" label="PAD (mmHg)" :disabled="$isLocked" />
                        <x-stark-input name="heart_rate" type="number" wire:model.live.debounce.300ms="heart_rate" label="FC (lpm)" :disabled="$isLocked" />
                        <x-stark-input name="respiratory_rate" type="number" wire:model.live.debounce.300ms="respiratory_rate" label="FR (rpm)" :disabled="$isLocked" />
                        <x-stark-input name="temperature_c" type="number" step="0.1" wire:model.live.debounce.300ms="temperature_c" label="Temp (°C)" :disabled="$isLocked" />
                        <x-stark-input name="spo2" type="number" wire:model.live.debounce.300ms="spo2" label="SpO₂ (%)" :disabled="$isLocked" />
                        <x-stark-input name="weight_kg" type="number" step="0.1" wire:model.live.debounce.300ms="weight_kg" label="Peso (kg)" :disabled="$isLocked" />
                        <x-stark-input name="height_cm" type="number" step="0.1" wire:model.live.debounce.300ms="height_cm" label="Talla (cm)" :disabled="$isLocked" />

                        <div class="col-span-2 flex items-center justify-between rounded-sm border-2 border-stark-dark bg-stark-surface px-3 py-2 sm:col-span-4">
                            <span class="font-display text-xs font-bold text-stark-dark">IMC calculado automáticamente</span>
                            <span class="font-mono text-sm font-bold tabular-nums text-stark-brand" data-test="bmi-preview">
                                {{ $this->bmiPreview['bmi'] !== null ? number_format($this->bmiPreview['bmi'], 1) : '--' }} kg/m² · {{ $this->bmiPreview['category'] }}
                            </span>
                        </div>
                    </div>

                    <x-stark-input name="chief_complaint" wire:model.blur="chief_complaint" label="Motivo de consulta" placeholder="Ej. Control hipertensión arterial" :disabled="$isLocked" />

                    <div>
                        <label for="subjective" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            S: Subjetivo (enfermedad actual)
                        </label>
                        <textarea
                            id="subjective"
                            rows="3"
                            wire:model.blur="subjective"
                            @disabled($isLocked)
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-sm text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                        @error('subjective')
                            <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="objective" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            O: Objetivo (examen físico)
                        </label>
                        <textarea
                            id="objective"
                            rows="3"
                            wire:model.blur="objective"
                            @disabled($isLocked)
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-sm text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>

                    <div>
                        <label for="analysis" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            A: Análisis clínico
                        </label>
                        <textarea
                            id="analysis"
                            rows="2"
                            wire:model.blur="analysis"
                            @disabled($isLocked)
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-sm text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>

                    <div>
                        <label for="plan" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            P: Plan de manejo
                        </label>
                        <textarea
                            id="plan"
                            rows="2"
                            wire:model.blur="plan"
                            @disabled($isLocked)
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-sm text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>

                    {{-- Diagnósticos CIE-10 / CIE-11 --}}
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <x-stark-input
                            name="diagnosisQuery"
                            wire:model.live.debounce.250ms="diagnosisQuery"
                            label="Agregar diagnóstico (CIE-10 / CIE-11)"
                            placeholder="Buscar código o nombre (ej. I10X, Hipertensión, BA00)"
                            :disabled="$isLocked"
                        />

                        @if ($this->matchingDiagnoses->isNotEmpty())
                            <div class="divide-y divide-stark-border rounded-sm border-2 border-stark-dark bg-stark-surface">
                                @foreach ($this->matchingDiagnoses as $dxOption)
                                    <button
                                        type="button"
                                        wire:click="addDiagnosis({{ $dxOption->id }})"
                                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs hover:bg-stark-surface2 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                    >
                                        <span class="font-medium text-stark-text">{{ $dxOption->description }}</span>
                                        <span class="font-mono font-bold tabular-nums text-stark-dark">{{ $dxOption->system->label() }} {{ $dxOption->code }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <div class="space-y-2">
                            @forelse ($diagnoses as $idx => $dx)
                                <div wire:key="dx-{{ $idx }}" class="space-y-2 rounded-sm border-2 border-stark-dark bg-stark-surface2 px-3 py-2 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono font-bold tabular-nums text-stark-dark">{{ strtoupper($dx['system']) }} {{ $dx['code'] }}</span>
                                            <span class="mx-1 text-stark-border">·</span>
                                            <span class="font-medium text-stark-text">{{ $dx['description'] }}</span>
                                        </div>
                                        @if (! $isLocked)
                                            <x-stark-button type="button" variant="danger" size="sm" wire:click="removeDiagnosis({{ $idx }})">
                                                Quitar
                                            </x-stark-button>
                                        @endif
                                    </div>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <select
                                            aria-label="Rol del diagnóstico {{ $dx['code'] }}"
                                            wire:change="updateDiagnosisMeta({{ $idx }}, 'diagnosis_role', $event.target.value)"
                                            @disabled($isLocked)
                                            class="w-full rounded-sm border border-stark-border bg-stark-surface px-2 py-1 text-xs text-stark-text"
                                        >
                                            @foreach (\App\Enums\DiagnosisRole::cases() as $roleCase)
                                                <option value="{{ $roleCase->value }}" @selected($dx['diagnosis_role'] === $roleCase->value)>
                                                    {{ $roleCase->label() }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <select
                                            aria-label="Tipo de confirmación {{ $dx['code'] }}"
                                            wire:change="updateDiagnosisMeta({{ $idx }}, 'confirmation_type', $event.target.value)"
                                            @disabled($isLocked)
                                            class="w-full rounded-sm border border-stark-border bg-stark-surface px-2 py-1 text-xs text-stark-text"
                                        >
                                            @foreach (\App\Enums\DiagnosisConfirmationType::cases() as $confCase)
                                                <option value="{{ $confCase->value }}" @selected($dx['confirmation_type'] === $confCase->value)>
                                                    {{ $confCase->value }} · {{ $confCase->label() }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            @empty
                                <p class="text-xs text-stark-muted">Aún no se han asociado diagnósticos CIE-10/CIE-11 (obligatorio al menos 1 para firmar).</p>
                            @endforelse
                        </div>

                        @error('diagnoses')
                            <p class="text-xs font-medium text-stark-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-stark-card>
        </div>

        {{-- Columna 3: Salidas, Fórmulas, Órdenes y RIPS Transparente --}}
        <div class="space-y-4 xl:col-span-4">
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">3 · Salidas, CUPS y RIPS 2026</span>
                        <x-status-badge variant="alt">Res. 948/2026</x-status-badge>
                    </div>
                </x-slot:header>

                <div class="space-y-4 text-sm">
                    <x-stark-select name="payer_contract_id" wire:model.live="payer_contract_id" label="Contrato pagador / CUCON" :disabled="$isLocked">
                        <option value="">Atención particular / Sin contrato</option>
                        @foreach ($this->activeContracts as $contract)
                            <option value="{{ $contract->id }}">{{ $contract->payer_name }} · {{ $contract->cucon_code }}</option>
                        @endforeach
                    </x-stark-select>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-stark-select name="attention_purpose_code" wire:model.live="attention_purpose_code" label="Finalidad de la atención" :disabled="$isLocked">
                            @foreach (\App\Support\Rips\RipsReference::table('purposes') as $code => $purpose)
                                <option value="{{ $code }}">{{ $code }} · {{ $purpose['name'] }}{{ $purpose['consultation'] ? '' : ' (solo procedimientos)' }}{{ $purpose['procedure'] ? '' : ' (solo consultas)' }}</option>
                            @endforeach
                        </x-stark-select>

                        <x-stark-select name="external_cause_code" wire:model.live="external_cause_code" label="Causa que motiva la atención" :disabled="$isLocked">
                            @foreach (\App\Support\Rips\RipsReference::options('external_causes') as $code => $name)
                                <option value="{{ $code }}">{{ $code }} · {{ $name }}</option>
                            @endforeach
                        </x-stark-select>
                    </div>

                    <x-stark-select name="user_type_code" wire:model.live="user_type_code" label="Tipo de usuario RIPS" :disabled="$isLocked">
                        <option value="">Automático según contrato y régimen</option>
                        @foreach (\App\Support\Rips\RipsReference::options('user_types') as $code => $name)
                            <option value="{{ $code }}">{{ $code }} · {{ $name }}</option>
                        @endforeach
                    </x-stark-select>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-stark-input name="authorization_number" wire:model.blur="authorization_number" label="Autorización EPS" placeholder="AUT-2026-..." :disabled="$isLocked" />
                        <x-stark-input name="siras_registration_number" wire:model.blur="siras_registration_number" label="Registro SIRAS" placeholder="Obligatorio si es SOAT" :disabled="$isLocked" />
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <label class="flex items-center gap-2 font-medium text-stark-text">
                            <input type="checkbox" wire:model.live="disability_issued" @disabled($isLocked) class="size-4 rounded-sm border-2 border-stark-dark" />
                            Se expidió incapacidad
                        </label>
                        <p class="text-stark-muted">
                            Medicamentos dispensados:
                            <span class="font-mono font-bold tabular-nums text-stark-dark" data-test="dispensing-total">COP {{ number_format((float) $encounter->dispensing_amount, 0, ',', '.') }}</span>
                        </p>
                    </div>

                    {{-- Procedimientos CUPS --}}
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <x-stark-input
                            name="procedureQuery"
                            wire:model.live.debounce.250ms="procedureQuery"
                            label="Agregar código CUPS"
                            placeholder="Buscar CUPS (ej. 890201, electrocardiograma)"
                            :disabled="$isLocked"
                        />

                        @if ($this->matchingProcedures->isNotEmpty())
                            <div class="divide-y divide-stark-border rounded-sm border-2 border-stark-dark bg-stark-surface">
                                @foreach ($this->matchingProcedures as $procOption)
                                    <button
                                        type="button"
                                        wire:click="addProcedure({{ $procOption->id }})"
                                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs hover:bg-stark-surface2 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                    >
                                        <span class="font-medium text-stark-text">{{ $procOption->description }}</span>
                                        <span class="font-mono font-bold tabular-nums text-stark-brand">{{ $procOption->code }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @foreach ($procedures as $idx => $proc)
                            <div wire:key="proc-{{ $idx }}" class="space-y-2 rounded-sm border-2 border-stark-dark bg-stark-surface2 px-3 py-2 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-mono font-bold tabular-nums text-stark-brand">{{ $proc['cups_code'] }}</span>
                                        <span class="mx-1 text-stark-border">·</span>
                                        <span class="text-stark-text">{{ $proc['description'] }}</span>
                                    </div>
                                    @if (! $isLocked)
                                        <x-stark-button type="button" variant="danger" size="sm" wire:click="removeProcedure({{ $idx }})">
                                            Quitar
                                        </x-stark-button>
                                    @endif
                                </div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label class="flex items-center gap-1.5 text-[11px] font-medium text-stark-muted">
                                        <span>Cant.:</span>
                                        <input
                                            type="number"
                                            min="1"
                                            max="99"
                                            value="{{ $proc['quantity'] }}"
                                            wire:change="updateProcedureMeta({{ $idx }}, 'quantity', $event.target.value)"
                                            @disabled($isLocked)
                                            aria-label="Cantidad CUPS {{ $proc['cups_code'] }}"
                                            class="w-20 rounded-sm border border-stark-border bg-stark-surface px-2 py-1 font-mono text-xs tabular-nums text-stark-dark"
                                        />
                                    </label>
                                    <label class="flex items-center gap-1.5 text-[11px] font-medium text-stark-muted">
                                        <span>Valor COP:</span>
                                        <input
                                            type="number"
                                            min="0"
                                            step="100"
                                            value="{{ $proc['unit_value'] ?? '' }}"
                                            wire:change="updateProcedureMeta({{ $idx }}, 'unit_value', $event.target.value)"
                                            @disabled($isLocked)
                                            placeholder="Tarifa"
                                            aria-label="Valor unitario CUPS {{ $proc['cups_code'] }}"
                                            class="w-28 rounded-sm border border-stark-border bg-stark-surface px-2 py-1 font-mono text-xs tabular-nums text-stark-dark"
                                        />
                                    </label>
                                </div>
                                @if (! str_starts_with((string) $proc['service_group_code'], \App\Support\Rips\RipsReference::OTHER_SERVICE_PREFIX))
                                    <label class="flex items-center gap-1.5 text-[11px] font-medium text-stark-muted">
                                        <span class="shrink-0">Servicio:</span>
                                        <select
                                            wire:change="updateProcedureMeta({{ $idx }}, 'service_code', $event.target.value)"
                                            @disabled($isLocked)
                                            aria-label="Servicio habilitado CUPS {{ $proc['cups_code'] }}"
                                            class="w-full rounded-sm border border-stark-border bg-stark-surface px-2 py-1 text-xs text-stark-dark"
                                        >
                                            <option value="">El del catálogo o del profesional</option>
                                            @foreach ($this->servicesForGroup($proc['service_group_code']) as $code => $name)
                                                <option value="{{ $code }}" @selected((string) $code === (string) ($proc['service_code'] ?? ''))>{{ $code }} · {{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Fórmula médica --}}
                    @php
                        $allowsRx = $encounter->encounter_type->allowsPrescriptions();
                        $hasPreviousRx = $this->previousEncounter?->evolution?->prescriptions_encrypted !== null
                            && $this->previousEncounter->evolution->prescriptions_encrypted !== [];
                    @endphp
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-display text-xs font-bold text-stark-dark">Fórmula médica</p>
                            @if (! $isLocked && $allowsRx && $hasPreviousRx)
                                <x-stark-button
                                    type="button"
                                    variant="white"
                                    size="sm"
                                    wire:click="repeatPreviousPrescriptions"
                                    data-test="repeat-previous-rx"
                                >
                                    Repetir fórmula previa
                                </x-stark-button>
                            @endif
                        </div>

                        @if (! $allowsRx)
                            <div role="alert" class="rounded-sm border-2 border-stark-warning bg-stark-warning-bg px-3 py-2 text-xs font-semibold text-stark-warning" data-test="teleorientation-rx-blocked">
                                Res. 1644/2026: La modalidad Teleorientación no permite prescripción de medicamentos.
                            </div>
                        @elseif (! $isLocked)
                            <div class="space-y-2">
                                <x-stark-input
                                    name="medicationQuery"
                                    wire:model.live.debounce.250ms="medicationQuery"
                                    label="Buscar en catálogo CUM / IUM / DCI"
                                    placeholder="Ej. Losartán, Metformina, 59606-10"
                                />
                                @if ($this->matchingMedications->isNotEmpty())
                                    <div class="divide-y divide-stark-border rounded-sm border-2 border-stark-dark bg-stark-surface">
                                        @foreach ($this->matchingMedications as $medOption)
                                            <button
                                                type="button"
                                                wire:click="selectMedication({{ $medOption->id }})"
                                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs hover:bg-stark-surface2 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                            >
                                                <span class="min-w-0">
                                                    <span class="block font-medium text-stark-text">{{ $medOption->dci_name }} {{ $medOption->concentration }}</span>
                                                    @if ($medOption->product_name)
                                                        <span class="block text-[11px] text-stark-muted">{{ $medOption->product_name }}</span>
                                                    @endif
                                                </span>
                                                <span class="shrink-0 font-mono font-bold tabular-nums text-stark-dark">CUM {{ $medOption->cum_code }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <x-stark-input name="newMedication" wire:model="newMedication" label="Medicamento" placeholder="Losartán 50 mg" />
                                <x-stark-input name="newCumCode" wire:model="newCumCode" label="Código CUM (opcional)" placeholder="59606-10" />
                                <x-stark-input name="newDosage" wire:model="newDosage" label="Dosis" placeholder="1 tableta" />
                                <x-stark-input name="newFrequency" wire:model="newFrequency" label="Frecuencia" placeholder="Cada 12 horas" />
                                <x-stark-input name="newDuration" wire:model="newDuration" label="Duración" placeholder="30 días" />
                                <x-stark-input name="newTreatmentDays" type="number" min="1" max="365" wire:model="newTreatmentDays" label="Días tratamiento" />
                                <x-stark-input name="newQuantity" type="number" min="1" max="999" wire:model="newQuantity" label="Cantidad" />
                                <x-stark-select name="newDispenseUnit" wire:model="newDispenseUnit" label="Unidad de dispensación">
                                    <option value="">Seleccione</option>
                                    @foreach (\App\Support\Rips\RipsReference::options('dispense_units') as $code => $name)
                                        <option value="{{ $code }}">{{ $name }}</option>
                                    @endforeach
                                </x-stark-select>
                                <x-stark-input name="newUnitValue" type="number" min="0" step="0.01" wire:model="newUnitValue" label="Valor unitario si la clínica lo dispensa (COP)" />
                            </div>
                            <x-stark-button type="button" variant="secondary" size="sm" wire:click="addPrescription">
                                Agregar medicamento
                            </x-stark-button>
                        @endif

                        @foreach ($prescriptions as $idx => $item)
                            <div wire:key="rx-{{ $idx }}" class="flex items-center justify-between gap-2 rounded-sm border border-stark-border bg-stark-surface2 px-3 py-2 text-xs">
                                <div>
                                    <p class="font-bold text-stark-dark">
                                        {{ $item['medication'] }}
                                        @if (! empty($item['cum_code']))
                                            <span class="ml-1 font-mono text-[11px] text-stark-alt">CUM {{ $item['cum_code'] }}</span>
                                        @endif
                                    </p>
                                    <p class="text-stark-muted">{{ $item['dosage'] }}, {{ $item['frequency'] }} ({{ $item['duration'] }})</p>
                                    @if ((float) ($item['unit_value'] ?? 0) > 0)
                                        <p class="font-mono tabular-nums text-stark-muted">Dispensado: {{ $item['quantity'] ?? 1 }} × COP {{ number_format((float) $item['unit_value'], 0, ',', '.') }}</p>
                                    @endif
                                </div>
                                @if (! $isLocked)
                                    <x-stark-button type="button" variant="danger" size="sm" wire:click="removePrescription({{ $idx }})">
                                        Quitar
                                    </x-stark-button>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Órdenes médicas --}}
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <p class="font-display text-xs font-bold text-stark-dark">Órdenes e interconsultas</p>
                        @if (! $isLocked)
                            <div class="grid gap-2 sm:grid-cols-2">
                                <x-stark-select name="newOrderType" wire:model="newOrderType" label="Tipo de orden">
                                    <option value="Laboratorio">Laboratorio</option>
                                    <option value="Imágenes">Imágenes diagnósticas</option>
                                    <option value="Interconsulta">Interconsulta</option>
                                </x-stark-select>
                                <x-stark-select name="newOrderPriority" wire:model="newOrderPriority" label="Prioridad">
                                    <option value="Rutina">Rutina</option>
                                    <option value="Prioritaria">Prioritaria</option>
                                </x-stark-select>
                            </div>
                            <x-stark-input name="newOrderDescription" wire:model="newOrderDescription" label="Detalle de la orden" placeholder="Perfil lipídico y creatinina sérica" />
                            <x-stark-button type="button" variant="secondary" size="sm" wire:click="addOrder">
                                Agregar orden
                            </x-stark-button>
                        @endif

                        @foreach ($orders as $idx => $order)
                            <div wire:key="ord-{{ $idx }}" class="flex items-center justify-between gap-2 rounded-sm border border-stark-border bg-stark-surface2 px-3 py-2 text-xs">
                                <div>
                                    <p class="font-bold text-stark-dark">{{ $order['order_type'] }} ({{ $order['priority'] }})</p>
                                    <p class="text-stark-muted">{{ $order['description'] }}</p>
                                </div>
                                @if (! $isLocked)
                                    <x-stark-button type="button" variant="danger" size="sm" wire:click="removeOrder({{ $idx }})">
                                        Quitar
                                    </x-stark-button>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Salidas PDF con código QR verificable (1 clic) --}}
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <p class="font-display text-xs font-bold text-stark-dark">Salidas clínicas PDF y QR</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @if ($allowsRx)
                                <x-stark-button
                                    :href="route('clinical-documents.download', ['encounter' => $encounter, 'type' => 'prescription'])"
                                    variant="secondary"
                                    size="sm"
                                    data-test="download-rx-pdf"
                                >
                                    Fórmula PDF
                                </x-stark-button>
                                <x-stark-button
                                    :href="route('clinical-documents.print', ['encounter' => $encounter, 'type' => 'prescription'])"
                                    target="_blank"
                                    rel="noopener"
                                    variant="white"
                                    size="sm"
                                >
                                    Imprimir fórmula + QR
                                </x-stark-button>
                            @endif
                            <x-stark-button
                                :href="route('clinical-documents.download', ['encounter' => $encounter, 'type' => 'orders'])"
                                variant="secondary"
                                size="sm"
                            >
                                Órdenes PDF
                            </x-stark-button>
                            <x-stark-button
                                :href="route('clinical-documents.print', ['encounter' => $encounter, 'type' => 'orders'])"
                                target="_blank"
                                rel="noopener"
                                variant="white"
                                size="sm"
                            >
                                Imprimir órdenes + QR
                            </x-stark-button>
                            <x-stark-button
                                :href="route('clinical-documents.download', ['encounter' => $encounter, 'type' => 'summary'])"
                                variant="dark"
                                size="sm"
                            >
                                Resumen HCE PDF
                            </x-stark-button>
                            <x-stark-button
                                :href="route('clinical-documents.print', ['encounter' => $encounter, 'type' => 'summary'])"
                                target="_blank"
                                rel="noopener"
                                variant="white"
                                size="sm"
                            >
                                Imprimir resumen + QR
                            </x-stark-button>
                        </div>
                    </div>

                    {{-- Consentimiento informado cifrado --}}
                    <div class="space-y-2 border-t-2 border-stark-border pt-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-display text-xs font-bold text-stark-dark">Consentimientos informados</p>
                            @can('signConsent', $encounter)
                                <x-stark-button type="button" variant="white" size="sm" wire:click="$toggle('showConsentForm')" data-test="toggle-consent-form">
                                    {{ $showConsentForm ? 'Ocultar' : 'Registrar' }}
                                </x-stark-button>
                            @endcan
                        </div>

                        @if ($showConsentForm)
                            @can('signConsent', $encounter)
                                <form wire:submit="signConsent" class="space-y-2 rounded-sm border-2 border-stark-dark bg-stark-surface2 p-3">
                                    <x-stark-input name="consentProcedureName" wire:model="consentProcedureName" label="Procedimiento" required />
                                    <x-stark-input name="consentSignerName" wire:model="consentSignerName" label="Nombre firmante" required />
                                    <div>
                                        <label for="consentContent" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                                            Texto del consentimiento
                                        </label>
                                        <textarea
                                            id="consentContent"
                                            rows="2"
                                            wire:model="consentContent"
                                            required
                                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-2.5 py-1.5 text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                        ></textarea>
                                    </div>
                                    <label for="consentAccepted" class="flex items-center gap-2 text-xs text-stark-text">
                                        <input id="consentAccepted" type="checkbox" wire:model="consentAccepted" class="size-4 accent-stark-brand" />
                                        Paciente o representante acepta expresamente
                                    </label>
                                    <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-consent">
                                        Firmar y archivar cifrado
                                    </x-stark-button>
                                </form>
                            @endcan
                        @endif

                        @foreach ($encounter->informedConsents as $consent)
                            <div wire:key="consent-{{ $consent->id }}" class="rounded-sm border border-stark-success bg-stark-success-bg/50 px-3 py-2 text-xs">
                                <p class="font-bold text-stark-dark">{{ $consent->procedure_name }}</p>
                                <p class="text-stark-muted">
                                    Firmante: {{ $consent->signer_name_encrypted }} ({{ $consent->signed_at->setTimezone($this->displayTimezone())->format('Y-m-d H:i') }})
                                </p>
                            </div>
                        @endforeach
                    </div>

                    {{-- Historial inmutable de notas aclaratorias --}}
                    @if ($encounter->addenda->isNotEmpty())
                        <div class="space-y-2 border-t-2 border-stark-border pt-3">
                            <p class="font-display text-xs font-bold text-stark-dark">Notas aclaratorias inmutables</p>
                            @foreach ($encounter->addenda as $addendum)
                                <div wire:key="addendum-{{ $addendum->id }}" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 p-2.5 text-xs">
                                    <p class="font-bold text-stark-dark">{{ $addendum->reason }}</p>
                                    <p class="mt-1 text-stark-text">{{ $addendum->addendum_text_encrypted }}</p>
                                    <p class="mt-1 font-mono text-[11px] text-stark-muted">
                                        {{ $addendum->author?->name ?? 'Profesional' }} ({{ $addendum->created_at?->setTimezone($this->displayTimezone())->format('Y-m-d H:i') }})
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-stark-card>
        </div>
    </div>
</section>
