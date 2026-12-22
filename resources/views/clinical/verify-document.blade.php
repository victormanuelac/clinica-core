<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head', ['title' => 'Verificación de Documento Clínico'])
    </head>
    <body class="min-h-screen bg-stark-bg px-4 py-10 text-stark-text antialiased">
        <main class="mx-auto max-w-2xl">
            <x-stark-card>
                <x-slot:header>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-display text-sm font-bold">Verificación de Autenticidad Clínica</span>
                        <x-status-badge :variant="$documentToken->isValid() ? 'success' : 'danger'">
                            {{ $documentToken->isValid() ? 'Documento auténtico' : 'Documento revocado' }}
                        </x-status-badge>
                    </div>
                </x-slot:header>

                <div class="space-y-4 text-sm">
                    <div class="border-b-2 border-stark-border pb-3">
                        {{-- unslop-anything-ignore heavy-weight --}}
                        <h1 class="font-display text-xl font-black text-stark-dark">{{ $clinicName }}</h1>
                        <p class="mt-1 text-xs text-stark-muted">
                            Verificación pública conforme a Ley 1581 de 2012: únicamente confirma metadatos institucionales y profesionales sin exponer datos ni diagnósticos del paciente.
                        </p>
                    </div>

                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3">
                            <dt class="text-xs text-stark-muted">Documento</dt>
                            <dd class="mt-0.5 font-display font-bold text-stark-dark">{{ $documentToken->document_type->label() }}</dd>
                            <dd class="font-mono text-xs tabular-nums text-stark-muted">{{ $documentToken->document_number }}</dd>
                        </div>

                        <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3">
                            <dt class="text-xs text-stark-muted">Código REPS IPS</dt>
                            <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">
                                {{ $documentToken->clinic_reps_code ?? 'Registrado en IPS' }}
                            </dd>
                            @if ($clinicNit)
                                <dd class="font-mono text-xs tabular-nums text-stark-muted">NIT {{ $clinicNit }}</dd>
                            @endif
                        </div>

                        <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3">
                            <dt class="text-xs text-stark-muted">Registro ReTHUS profesional</dt>
                            <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">{{ $documentToken->professional_rethus }}</dd>
                        </div>

                        <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3">
                            <dt class="text-xs text-stark-muted">Fecha y hora de emisión</dt>
                            <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">
                                {{ $documentToken->issued_at->setTimezone($timezone)->format('Y-m-d H:i:s') }}
                            </dd>
                        </div>
                    </dl>

                    <div class="rounded-sm border-2 border-stark-dark bg-stark-surface2 p-3">
                        <p class="font-display text-xs font-bold text-stark-dark">Huella criptográfica SHA-256</p>
                        <p class="mt-1 break-all font-mono text-xs text-stark-muted">{{ $documentToken->document_hash_sha256 }}</p>
                    </div>
                </div>
            </x-stark-card>
        </main>
    </body>
</html>
