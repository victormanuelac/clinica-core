<div
    x-data="{
        open: false,
        toggle() {
            this.open = ! this.open;
            if (this.open) {
                this.$nextTick(() => this.$refs.paletteInput?.focus());
            }
        },
        close() {
            this.open = false;
        },
    }"
    x-on:keydown.window.ctrl.k.prevent="toggle()"
    x-on:keydown.window.meta.k.prevent="toggle()"
    x-on:keydown.escape.window="close()"
>
    <button
        type="button"
        x-on:click="toggle()"
        data-test="command-palette-trigger"
        class="flex w-full items-center justify-between gap-2 rounded-sm border-2 border-stark-dark bg-stark-surface2 px-3 py-1.5 text-xs text-stark-muted transition-colors hover:bg-stark-bg hover:text-stark-text focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
    >
        <span class="flex items-center gap-2">
            <flux:icon.magnifying-glass class="size-3.5 text-stark-text" />
            <span>Búsqueda rápida</span>
        </span>
        <kbd class="rounded-xs border border-stark-dark bg-stark-surface px-1.5 py-0.5 font-mono text-[11px] font-bold text-stark-dark">Ctrl + K</kbd>
    </button>

    <div
        x-show="open"
        x-cloak
        class="fixed inset-0 z-50 flex items-start justify-center bg-stark-dark/55 p-4 pt-16"
        role="dialog"
        aria-modal="true"
        aria-label="Paleta rápida clínica"
    >
        <div
            x-on:click.outside="close()"
            class="w-full max-w-xl overflow-hidden rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal-lg"
        >
            <div class="flex items-center gap-3 border-b-2 border-stark-dark bg-stark-surface2 px-4 py-3">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-stark-dark" />
                <input
                    x-ref="paletteInput"
                    type="search"
                    wire:model.live.debounce.150ms="query"
                    aria-label="Buscar paciente por documento o nombre, especialista, código CIE o CUPS"
                    placeholder="Documento o nombre de paciente, especialista, CIE-10/11 o CUPS"
                    class="w-full rounded-xs bg-transparent text-sm text-stark-text placeholder:text-stark-muted focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                />
                <button
                    type="button"
                    x-on:click="close()"
                    class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 font-mono text-[11px] font-bold text-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                >
                    Esc
                </button>
            </div>

            <div class="max-h-96 divide-y-2 divide-stark-border overflow-y-auto p-4 text-sm">
                @if (app(\App\Support\Tenancy\TenantContext::class)->check())
                    <div class="pb-3">
                        <p class="mb-2 text-xs font-semibold text-stark-muted">Accesos directos</p>
                        <div class="flex flex-wrap gap-2">
                            @can('viewAny', \App\Models\Appointment::class)
                                <a href="{{ route('agenda.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Agenda clínica</a>
                            @endcan
                            @can('viewAny', \App\Models\ClinicalEncounter::class)
                                <a href="{{ route('hce.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Historia clínica</a>
                            @endcan
                            @can('viewAny', \App\Models\Patient::class)
                                <a href="{{ route('patients.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Pacientes</a>
                                <a href="{{ route('catalogs.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Catálogos CIE / CUPS</a>
                            @endcan
                            @can('viewAny', \App\Models\Professional::class)
                                <a href="{{ route('professionals.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Médicos y especialistas</a>
                            @endcan
                            @can('viewAny', \App\Models\ConsultingRoom::class)
                                <a href="{{ route('consulting-rooms.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Consultorios</a>
                            @endcan
                            @can('viewAny', \App\Models\User::class)
                                <a href="{{ route('users.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Usuarios y roles</a>
                            @endcan
                            @can('viewAny', \App\Models\PayerContract::class)
                                <a href="{{ route('contracts.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Contratos CUCON</a>
                            @endcan
                            @can('viewAny', \App\Models\RipsTransmission::class)
                                <a href="{{ route('rips.index') }}" wire:navigate x-on:click="close()" class="rounded-sm border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-semibold text-stark-dark hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">Pre-validación RIPS</a>
                            @endcan
                        </div>
                    </div>
                @endif

                @if ($this->matchedPatients->isNotEmpty())
                    <div class="py-3">
                        <p class="mb-2 text-xs font-semibold text-stark-muted">Pacientes</p>
                        <div class="space-y-1.5">
                            @foreach ($this->matchedPatients as $patient)
                                @php
                                    $patientTarget = auth()->user()?->can('viewAny', \App\Models\ClinicalEncounter::class)
                                        ? route('hce.overview', ['patient' => $patient])
                                        : route('patients.index');
                                @endphp
                                <a
                                    href="{{ $patientTarget }}"
                                    wire:navigate
                                    x-on:click="close()"
                                    class="flex items-center justify-between rounded-sm px-2 py-1.5 hover:bg-stark-surface2 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                >
                                    <span class="font-medium text-stark-text">{{ $patient->full_name_encrypted }}</span>
                                    <span class="font-mono text-xs tabular-nums text-stark-muted">{{ $patient->document_type->value }} {{ $patient->document_number_encrypted }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($this->matchedProfessionals->isNotEmpty())
                    <div class="py-3">
                        <p class="mb-2 text-xs font-semibold text-stark-muted">Médicos y especialistas visitantes</p>
                        <div class="space-y-1.5">
                            @foreach ($this->matchedProfessionals as $professional)
                                <a
                                    href="{{ route('agenda.index', ['prof' => $professional->id]) }}"
                                    wire:navigate
                                    x-on:click="close()"
                                    class="flex items-center justify-between gap-2 rounded-sm px-2 py-1.5 hover:bg-stark-surface2 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                >
                                    <div>
                                        <span class="font-medium text-stark-text">{{ $professional->user?->name ?? 'Profesional' }}</span>
                                        <span class="ml-1.5 text-xs text-stark-muted">· {{ $professional->specialty }}</span>
                                    </div>
                                    <x-status-badge :variant="$professional->isVisitingSpecialist() ? 'alt' : 'neutral'">
                                        {{ $professional->isVisitingSpecialist() ? 'Visitante' : 'Planta' }}
                                    </x-status-badge>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($this->matchedDiagnoses->isNotEmpty() || $this->matchedProcedures->isNotEmpty())
                    <div class="pt-3">
                        <p class="mb-2 text-xs font-semibold text-stark-muted">Catálogos CIE y CUPS</p>
                        <div class="space-y-1.5">
                            @foreach ($this->matchedDiagnoses as $diagnosis)
                                <div class="flex items-center justify-between gap-3 rounded-sm px-2 py-1 text-xs">
                                    <span class="text-stark-text">{{ $diagnosis->description }}</span>
                                    <span class="font-mono font-bold tabular-nums text-stark-dark">{{ $diagnosis->system->label() }} {{ $diagnosis->code }}</span>
                                </div>
                            @endforeach
                            @foreach ($this->matchedProcedures as $procedure)
                                <div class="flex items-center justify-between gap-3 rounded-sm px-2 py-1 text-xs">
                                    <span class="text-stark-text">{{ $procedure->description }}</span>
                                    <span class="font-mono font-bold tabular-nums text-stark-brand">CUPS {{ $procedure->code }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
