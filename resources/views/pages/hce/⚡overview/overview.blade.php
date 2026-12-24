@php
    $tz = $this->displayTimezone();
    $visits = $this->visits;
    $hasAllergies = is_string($patient->allergies_encrypted) && trim($patient->allergies_encrypted) !== '';
    $closedVisitsCount = $visits->filter(fn ($v) => $v->isClosed())->count();
    $openVisitsCount = $visits->count() - $closedVisitsCount;
    $latestVisit = $visits->first();
    $latestEvolution = $visits->first(fn ($v) => $v->evolution !== null)?->evolution;
@endphp

<section class="flex w-full flex-col gap-6">
    {{-- Encabezado del paciente --}}
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                {{-- unslop-anything-ignore heavy-weight --}}
                <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                    Historia clínica · {{ $patient->full_name_encrypted }}
                </h1>
                <x-status-badge variant="info">
                    {{ $patient->birth_date->age }} años · {{ $patient->biological_sex->value }}
                </x-status-badge>
            </div>
            <p class="mt-1 font-mono text-xs tabular-nums text-stark-muted">
                {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }}
                <span class="mx-1 text-stark-border">·</span>
                F. nac. {{ $patient->birth_date->format('Y-m-d') }}
                <span class="mx-1 text-stark-border">·</span>
                {{ $patient->affiliation_regime?->label() ?? 'Sin régimen' }}
                <span class="mx-1 text-stark-border">·</span>
                EPS: {{ $patient->eps_code ?? 'Particular / Sin asignar' }}
                @if ($patient->vida_code)
                    <span class="mx-1 text-stark-border">·</span>
                    VIDA {{ $patient->vida_code }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <x-stark-button :href="route('hce.index')" wire:navigate variant="white">
                <flux:icon.arrow-left class="size-4" />
                Volver al listado
            </x-stark-button>

            @can('create', \App\Models\ClinicalEncounter::class)
                <x-stark-button
                    type="button"
                    variant="brand"
                    wire:click="toggleNewConsultationForm"
                    data-test="toggle-new-consultation"
                >
                    <flux:icon.plus class="size-4" />
                    {{ $showConsultationForm ? 'Cancelar nueva consulta' : 'Nueva consulta' }}
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    {{-- Alerta permanente de alergias --}}
    <div
        role="alert"
        class="rounded-[6px] border-2 px-4 py-3 text-xs font-semibold shadow-brutal-sm {{ $hasAllergies ? 'border-stark-danger bg-stark-danger-bg text-stark-danger' : 'border-stark-border bg-stark-surface2 text-stark-muted' }}"
    >
        <div class="flex items-start gap-2.5">
            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0" />
            <div>
                @if ($hasAllergies)
                    <p class="font-display text-sm font-bold">Alerta de alergias registradas</p>
                    <p class="mt-0.5">{{ $patient->allergies_encrypted }}</p>
                @else
                    <p class="font-display font-bold">Sin alergias conocidas registradas</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Formulario de nueva consulta: SOLO se muestra al hacer clic en "Nueva consulta" --}}
    @if ($showConsultationForm)
        @can('create', \App\Models\ClinicalEncounter::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">Abrir nueva consulta clínica</span>
                        <x-status-badge variant="info">HCE en 3 columnas</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="startNewConsultation" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-stark-select name="professional_id" wire:model.live="professional_id" label="Profesional tratante" required>
                        <option value="">Seleccione un profesional</option>
                        @foreach ($this->professionals as $professional)
                            <option value="{{ $professional->id }}">
                                {{ $professional->user?->name ?? 'Profesional' }} ({{ $professional->specialty }})
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="encounter_type" wire:model="encounter_type" label="Modalidad de atención" required>
                        <option value="outpatient">Consulta ambulatoria</option>
                        <option value="telemedicine">Teleconsulta (permite prescripción)</option>
                        <option value="teleorientation">Teleorientación (sin prescripción · Res. 1644/2026)</option>
                    </x-stark-select>

                    @if ($this->consultingRooms->isNotEmpty())
                        <x-stark-select name="location_unit" wire:model="location_unit" label="Consultorio asignado">
                            <option value="">Sin consultorio específico</option>
                            @foreach ($this->consultingRooms as $room)
                                <option value="{{ $room->name }}">{{ $room->name }} ({{ $room->code }})</option>
                            @endforeach
                        </x-stark-select>
                    @else
                        <x-stark-input name="location_unit" wire:model="location_unit" label="Consultorio / Unidad" placeholder="Consultorio 101" />
                    @endif

                    <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-3">
                        <x-stark-button type="button" variant="white" wire:click="$set('showConsultationForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-new-consultation">
                            Iniciar consulta
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    {{-- Resumen clínico general (solo lectura) --}}
    <div class="grid gap-4 lg:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Visitas registradas</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $visits->count() }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-success-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-success">Consultas cerradas / firmadas</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $closedVisitsCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-info-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-info">En curso / abiertas</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $openVisitsCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Última atención</p>
            <p class="mt-0.5 font-mono text-sm font-bold tabular-nums text-stark-dark">
                {{ $latestVisit ? $latestVisit->opened_at->setTimezone($tz)->format('Y-m-d H:i') : 'Sin registros' }}
            </p>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Antecedentes relevantes registrados</span>
            </x-slot:header>
            <p class="text-xs leading-relaxed text-stark-text">
                {{ filled($latestEvolution?->personal_history_encrypted) ? $latestEvolution->personal_history_encrypted : 'Sin antecedentes personales registrados en evoluciones previas.' }}
            </p>
        </x-stark-card>

        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Medicación activa reportada</span>
            </x-slot:header>
            <p class="text-xs leading-relaxed text-stark-text">
                {{ filled($latestEvolution?->active_medications_encrypted) ? $latestEvolution->active_medications_encrypted : 'Sin medicación crónica registrada en evoluciones previas.' }}
            </p>
        </x-stark-card>
    </div>

    {{-- Historial cronológico de todas las visitas registradas --}}
    <x-stark-card contentClass="p-0">
        <x-slot:header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-display text-sm font-bold">Historial de consultas y atenciones</span>
                <span class="font-mono text-xs tabular-nums text-stark-border">{{ $visits->count() }} registradas</span>
            </div>
        </x-slot:header>

        <div class="divide-y-2 divide-stark-border">
            @forelse ($visits as $visit)
                @php
                    $openedLocal = $visit->opened_at->setTimezone($tz);
                    $evolution = $visit->evolution;
                    $vitals = is_array($evolution?->vital_signs) ? $evolution->vital_signs : [];
                    $principalDx = $visit->diagnoses->firstWhere('diagnosis_role', \App\Enums\DiagnosisRole::Principal);
                @endphp
                <div wire:key="visit-{{ $visit->id }}" class="space-y-4 bg-stark-surface p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-bold text-stark-dark">{{ $visit->encounter_number }}</span>
                                <span class="font-mono text-xs tabular-nums text-stark-muted">{{ $openedLocal->format('Y-m-d H:i') }}</span>
                                <x-status-badge :variant="$visit->status->badgeVariant()">
                                    {{ $visit->status->label() }}
                                </x-status-badge>
                                <x-status-badge variant="info">
                                    {{ $visit->encounter_type->label() }}
                                </x-status-badge>
                            </div>
                            <p class="text-xs text-stark-text">
                                <span class="font-semibold text-stark-dark">{{ $visit->professional?->user?->name ?? 'Profesional' }}</span>
                                ({{ $visit->professional?->specialty ?? 'Medicina' }})
                                @if ($visit->location_unit)
                                    · {{ $visit->location_unit }}
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($visit->isClosed())
                                <x-stark-button
                                    :href="route('hce.show', ['encounter' => $visit])"
                                    wire:navigate
                                    variant="white"
                                    size="sm"
                                >
                                    Ver detalle / Nota aclaratoria
                                </x-stark-button>
                                <x-stark-button
                                    :href="route('clinical-documents.download', ['encounter' => $visit, 'type' => 'summary'])"
                                    variant="secondary"
                                    size="sm"
                                >
                                    PDF
                                </x-stark-button>
                            @else
                                @can('update', $visit)
                                    <x-stark-button
                                        :href="route('hce.show', ['encounter' => $visit])"
                                        wire:navigate
                                        variant="brand"
                                        size="sm"
                                        data-test="continue-encounter-{{ $visit->id }}"
                                    >
                                        Continuar atención
                                    </x-stark-button>
                                @else
                                    <x-stark-button
                                        :href="route('hce.show', ['encounter' => $visit])"
                                        wire:navigate
                                        variant="white"
                                        size="sm"
                                    >
                                        Ver atención
                                    </x-stark-button>
                                @endcan
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-3 rounded-[6px] border-2 border-stark-border bg-stark-bg p-3.5 text-xs md:grid-cols-3">
                        <div class="space-y-1 md:col-span-2">
                            <p class="font-display font-bold text-stark-dark">
                                Motivo de consulta:
                                <span class="font-sans font-normal text-stark-text">
                                    {{ filled($evolution?->chief_complaint_encrypted) ? $evolution->chief_complaint_encrypted : 'Sin motivo registrado' }}
                                </span>
                            </p>
                            @if (filled($evolution?->analysis_encrypted))
                                <p class="text-stark-text">
                                    <strong class="font-display text-stark-dark">Análisis:</strong>
                                    {{ $evolution->analysis_encrypted }}
                                </p>
                            @endif
                            @if (filled($evolution?->plan_encrypted))
                                <p class="text-stark-text">
                                    <strong class="font-display text-stark-dark">Plan:</strong>
                                    {{ $evolution->plan_encrypted }}
                                </p>
                            @endif
                        </div>

                        <div class="space-y-1.5 border-t border-stark-border pt-2 md:border-t-0 md:border-l md:pl-3 md:pt-0">
                            <p class="font-display font-bold text-stark-dark">Diagnóstico y signos</p>
                            @if ($principalDx)
                                <p class="font-mono text-stark-dark">
                                    <span class="font-bold">{{ $principalDx->code }}</span> · {{ $principalDx->description }}
                                </p>
                            @else
                                <p class="text-stark-muted">Sin diagnóstico principal</p>
                            @endif

                            @if ($vitals !== [])
                                <p class="font-mono text-[11px] tabular-nums text-stark-muted">
                                    @if (isset($vitals['systolic_bp'], $vitals['diastolic_bp']))
                                        TA {{ $vitals['systolic_bp'] }}/{{ $vitals['diastolic_bp'] }}
                                    @endif
                                    @if (isset($vitals['heart_rate']))
                                        · FC {{ $vitals['heart_rate'] }}
                                    @endif
                                    @if (isset($vitals['bmi']))
                                        · IMC {{ $vitals['bmi'] }}
                                    @endif
                                </p>
                            @endif

                            @if ($visit->procedures->isNotEmpty())
                                <p class="text-[11px] text-stark-muted">
                                    CUPS: {{ $visit->procedures->pluck('cups_code')->implode(', ') }}
                                </p>
                            @endif
                        </div>
                    </div>

                    @if ($visit->addenda->isNotEmpty())
                        <div class="space-y-1.5 rounded-sm border-2 border-stark-border bg-stark-surface2 px-3 py-2 text-xs">
                            <p class="font-display font-bold text-stark-dark">Notas aclaratorias ({{ $visit->addenda->count() }})</p>
                            @foreach ($visit->addenda as $addendum)
                                <p wire:key="visit-addendum-{{ $addendum->id }}" class="text-stark-text">
                                    <span class="font-mono text-[11px] text-stark-muted">{{ $addendum->created_at?->setTimezone($tz)->format('Y-m-d H:i') }}</span>
                                    · <strong>{{ $addendum->reason }}:</strong> {{ $addendum->addendum_text_encrypted }}
                                </p>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="p-8 text-center text-sm text-stark-muted">
                    Este paciente aún no tiene consultas registradas. Haz clic en <strong>Nueva consulta</strong> para iniciar la primera atención.
                </div>
            @endforelse
        </div>
    </x-stark-card>
</section>
