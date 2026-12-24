<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Historias clínicas (HCE)</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Atenciones ambulatorias en 3 columnas bajo estándares OMS y captura transparente para Resolución 948 de 2026
            </p>
        </div>

        @can('create', \App\Models\ClinicalEncounter::class)
            <x-stark-button
                variant="brand"
                wire:click="$toggle('showOpenForm')"
                data-test="toggle-open-encounter"
            >
                <flux:icon.plus class="size-4" />
                {{ $showOpenForm ? 'Cerrar formulario' : 'Nueva consulta' }}
            </x-stark-button>
        @endcan
    </div>

    @if ($showOpenForm)
        @can('create', \App\Models\ClinicalEncounter::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">Nueva atención ambulatoria</span>
                        <x-status-badge variant="info">Cero doble digitación</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="openEncounter" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-stark-select name="patient_id" wire:model="patient_id" label="Paciente" required>
                        <option value="">Seleccione un paciente</option>
                        @foreach ($this->patients as $patient)
                            <option value="{{ $patient->id }}">
                                {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }} · {{ $patient->full_name_encrypted }}
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="professional_id" wire:model="professional_id" label="Profesional tratante" required>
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

                    <x-stark-input name="location_unit" wire:model="location_unit" label="Consultorio / Unidad" />

                    <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-4">
                        <x-stark-button type="button" variant="white" wire:click="$set('showOpenForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-open-encounter">
                            Iniciar atención
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Folio / Fecha</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Paciente</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Profesional</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Diagnóstico</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->encounters as $encounter)
                        @php
                            $principalDx = $encounter->diagnoses->firstWhere('diagnosis_role', \App\Enums\DiagnosisRole::Principal);
                            $openedLocal = $encounter->opened_at->setTimezone($this->displayTimezone());
                        @endphp
                        <tr wire:key="enc-{{ $encounter->id }}" class="bg-stark-surface transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">
                                <p class="font-bold text-stark-dark">{{ $encounter->encounter_number }}</p>
                                <p class="text-stark-muted">{{ $openedLocal->format('Y-m-d H:i') }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-display font-bold text-stark-dark">{{ $encounter->patient?->full_name_encrypted ?? 'Paciente' }}</p>
                                <p class="font-mono text-xs tabular-nums text-stark-muted">
                                    {{ $encounter->patient?->document_type->value }} {{ $encounter->patient?->document_number_encrypted }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs text-stark-text">
                                <p class="font-semibold">{{ $encounter->professional?->user?->name ?? 'Profesional' }}</p>
                                <p class="text-stark-muted">{{ $encounter->professional?->specialty }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-stark-text">
                                @if ($principalDx)
                                    <span class="font-mono font-bold text-stark-dark">{{ $principalDx->code }}</span>
                                    <span class="text-stark-muted">· {{ $principalDx->description }}</span>
                                @else
                                    <span class="text-stark-muted">Sin diagnóstico aún</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :variant="$encounter->status->badgeVariant()">
                                    {{ $encounter->status->label() }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($encounter->patient)
                                    <x-stark-button
                                        :href="route('hce.overview', ['patient' => $encounter->patient])"
                                        wire:navigate
                                        variant="secondary"
                                        size="sm"
                                        data-test="open-hce-overview-{{ $encounter->id }}"
                                    >
                                        Abrir HCE
                                    </x-stark-button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay atenciones clínicas registradas todavía. Puedes iniciar una desde la Agenda o con el botón superior.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
