<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>{{ $documentType->label() }} · {{ $token->document_number }}</title>
        <style>
            @page { margin: 16mm 14mm; }
            body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; color: #1C1008; background: {{ ($isPdfRender ?? false) ? '#FFFFFF' : '#FDFAF6' }}; margin: {{ ($isPdfRender ?? false) ? '0' : '24px' }}; font-size: 11px; line-height: 1.45; }
            .sheet { max-width: 820px; margin: 0 auto; border: 2px solid #1C1008; padding: 18px; background: #FFFFFF; }
            .header-table { width: 100%; border-collapse: collapse; border-bottom: 2px solid #1C1008; margin-bottom: 14px; }
            .header-table td { vertical-align: top; padding-bottom: 10px; }
            .title { font-size: 16px; font-weight: 700; margin: 0; }
            .meta { color: #6F6457; font-size: 10px; margin: 3px 0 0; }
            .box { border: 1.5px solid #C9BFB0; padding: 10px 12px; margin-bottom: 12px; background: #FDFAF6; page-break-inside: avoid; }
            .mono { font-family: 'DejaVu Sans Mono', monospace; }
            .footer-table { width: 100%; border-collapse: collapse; border-top: 2px solid #1C1008; margin-top: 16px; page-break-inside: avoid; }
            .footer-table td { vertical-align: middle; padding-top: 12px; }
            @media print {
                body { margin: 0; background: #FFFFFF; }
                .no-print { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="sheet">
            <table class="header-table">
                <tr>
                    <td style="width: 60%;">
                        <p class="title">{{ $tenant->name }}</p>
                        <p class="meta">NIT: {{ $tenant->nit ?? 'N/D' }} · Código REPS: <span class="mono">{{ $tenant->reps_code ?? 'Sin código REPS' }}</span></p>
                        <p class="meta">{{ $documentType->label() }} · <strong class="mono">{{ $token->document_number }}</strong> · Atención <span class="mono">{{ $encounter->encounter_number }}</span></p>
                    </td>
                    <td style="width: 40%; text-align: right;">
                        <p class="meta">Emisión: <span class="mono">{{ $token->issued_at->setTimezone($tenant->timezone)->format('Y-m-d H:i') }}</span></p>
                        <p class="meta">Profesional: {{ $encounter->professional?->user?->name ?? 'Profesional' }}</p>
                        <p class="meta">ReTHUS: <span class="mono">{{ $token->professional_rethus }}</span></p>
                    </td>
                </tr>
            </table>

            @if ($encounter->patient)
                <div class="box">
                    <strong>Paciente:</strong> {{ $encounter->patient->full_name_encrypted }}
                    · <span class="mono">{{ $encounter->patient->document_type->value }} {{ $encounter->patient->document_number_encrypted }}</span>
                    @if ($encounter->patient->birth_date)
                        · F. nac.: <span class="mono">{{ $encounter->patient->birth_date->format('Y-m-d') }}</span>
                    @endif
                    @if ($encounter->patient->eps_code)
                        · EPS: <span class="mono">{{ $encounter->patient->eps_code }}</span>
                    @endif
                </div>
            @endif

            @php
                $evolution = $encounter->evolution;
            @endphp

            @if ($documentType === \App\Enums\ClinicalDocumentType::Prescription)
                <div class="box">
                    <p style="margin-top: 0;"><strong>Fórmula médica</strong></p>
                    @forelse ($evolution?->prescriptions_encrypted ?? [] as $item)
                        <p style="margin: 6px 0;">
                            <strong>{{ $loop->iteration }}. {{ $item['medication'] }}</strong>
                            @if (! empty($item['cum_code']))
                                <span class="mono">(CUM {{ $item['cum_code'] }})</span>
                            @endif
                            <br />
                            Dosis: {{ $item['dosage'] }}, Frecuencia: {{ $item['frequency'] }} ({{ $item['duration'] }})
                        </p>
                    @empty
                        <p style="margin: 0; color: #6F6457;">No hay medicamentos formulados registrados en esta atención.</p>
                    @endforelse
                </div>
            @elseif ($documentType === \App\Enums\ClinicalDocumentType::Orders)
                <div class="box">
                    <p style="margin-top: 0;"><strong>Órdenes médicas e interconsultas</strong></p>
                    @forelse ($evolution?->orders_encrypted ?? [] as $order)
                        <p style="margin: 6px 0;">
                            <strong>{{ $loop->iteration }}. {{ $order['order_type'] }} ({{ $order['priority'] }})</strong><br />
                            {{ $order['description'] }}
                        </p>
                    @empty
                        <p style="margin: 0; color: #6F6457;">No hay órdenes médicas registradas en esta atención.</p>
                    @endforelse
                </div>
            @else
                @php
                    $vitals = $evolution?->vital_signs ?? [];
                @endphp
                @if (is_array($vitals) && $vitals !== [])
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Signos vitales y antropometría</strong></p>
                        <p style="margin: 0;">
                            @if (isset($vitals['systolic_bp']) || isset($vitals['diastolic_bp']))
                                TA: <span class="mono">{{ $vitals['systolic_bp'] ?? '-' }}/{{ $vitals['diastolic_bp'] ?? '-' }} mmHg</span> ·
                            @endif
                            @if (isset($vitals['heart_rate']))
                                FC: <span class="mono">{{ $vitals['heart_rate'] }} lpm</span> ·
                            @endif
                            @if (isset($vitals['respiratory_rate']))
                                FR: <span class="mono">{{ $vitals['respiratory_rate'] }} rpm</span> ·
                            @endif
                            @if (isset($vitals['temperature_c']))
                                Temp: <span class="mono">{{ $vitals['temperature_c'] }} °C</span> ·
                            @endif
                            @if (isset($vitals['spo2']))
                                SpO2: <span class="mono">{{ $vitals['spo2'] }}%</span> ·
                            @endif
                            @if (isset($vitals['weight_kg']))
                                Peso: <span class="mono">{{ $vitals['weight_kg'] }} kg</span> ·
                            @endif
                            @if (isset($vitals['height_cm']))
                                Talla: <span class="mono">{{ $vitals['height_cm'] }} cm</span>
                            @endif
                            @if (isset($vitals['bmi']))
                                · IMC: <span class="mono">{{ $vitals['bmi'] }}</span>
                            @endif
                        </p>
                    </div>
                @endif

                <div class="box">
                    <p style="margin-top: 0;"><strong>Resumen de atención clínica (SOAP)</strong></p>
                    <p><strong>Motivo:</strong> {{ $evolution?->chief_complaint_encrypted ?? 'N/D' }}</p>
                    <p><strong>Subjetivo:</strong> {{ $evolution?->subjective_encrypted ?? 'N/D' }}</p>
                    <p><strong>Objetivo:</strong> {{ $evolution?->objective_encrypted ?? 'N/D' }}</p>
                    <p><strong>Análisis:</strong> {{ $evolution?->analysis_encrypted ?? 'N/D' }}</p>
                    <p style="margin-bottom: 0;"><strong>Plan de manejo:</strong> {{ $evolution?->plan_encrypted ?? 'N/D' }}</p>
                </div>

                @if ($encounter->diagnoses->isNotEmpty())
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Diagnósticos CIE-10 / CIE-11</strong></p>
                        @foreach ($encounter->diagnoses as $dx)
                            <p style="margin: 4px 0;">
                                <span class="mono">{{ strtoupper($dx->system->value) }} {{ $dx->code }}</span> · {{ $dx->description }} ({{ $dx->diagnosis_role->label() }} · {{ $dx->confirmation_type->label() }})
                            </p>
                        @endforeach
                    </div>
                @endif

                @if ($encounter->procedures->isNotEmpty())
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Procedimientos realizados (CUPS)</strong></p>
                        @foreach ($encounter->procedures as $proc)
                            <p style="margin: 4px 0;">
                                <span class="mono">{{ $proc->cups_code }}</span> · {{ $proc->description }} (Cant. {{ $proc->quantity }})
                            </p>
                        @endforeach
                    </div>
                @endif

                @if (! empty($evolution?->prescriptions_encrypted))
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Fórmula médica prescrita</strong></p>
                        @foreach ($evolution->prescriptions_encrypted as $rx)
                            <p style="margin: 4px 0;">
                                <strong>{{ $rx['medication'] }}</strong>
                                @if (! empty($rx['cum_code']))
                                    <span class="mono">(CUM {{ $rx['cum_code'] }})</span>
                                @endif
                                — {{ $rx['dosage'] }}, {{ $rx['frequency'] }} ({{ $rx['duration'] }})
                            </p>
                        @endforeach
                    </div>
                @endif

                @if (! empty($evolution?->orders_encrypted))
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Órdenes médicas e interconsultas</strong></p>
                        @foreach ($evolution->orders_encrypted as $ord)
                            <p style="margin: 4px 0;">
                                <strong>{{ $ord['order_type'] }} ({{ $ord['priority'] }}):</strong> {{ $ord['description'] }}
                            </p>
                        @endforeach
                    </div>
                @endif

                @if ($encounter->informedConsents->isNotEmpty())
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Consentimientos informados firmados</strong></p>
                        @foreach ($encounter->informedConsents as $consent)
                            <p style="margin: 4px 0;">
                                <strong>{{ $consent->procedure_name }}</strong> · Firmado por {{ $consent->signer_name_encrypted }}
                                ({{ $consent->signed_at->setTimezone($tenant->timezone)->format('Y-m-d H:i') }})
                                · <span class="mono">SHA-256 {{ substr($consent->content_hash_sha256, 0, 16) }}...</span>
                            </p>
                        @endforeach
                    </div>
                @endif

                @if ($encounter->addenda->isNotEmpty())
                    <div class="box">
                        <p style="margin-top: 0;"><strong>Notas aclaratorias posteriores (Res. 1995/1999)</strong></p>
                        @foreach ($encounter->addenda as $addendum)
                            <p style="margin: 6px 0;">
                                <strong>{{ $addendum->reason }}</strong> ({{ $addendum->author?->name ?? 'Profesional' }})<br />
                                {{ $addendum->addendum_text_encrypted }}
                            </p>
                        @endforeach
                    </div>
                @endif
            @endif

            <table class="footer-table">
                <tr>
                    <td style="width: 74%; padding-right: 12px;">
                        <p style="margin: 0 0 4px;"><strong>Verificación pública de autenticidad</strong></p>
                        <p class="meta">Escanee el código QR para validar REPS de la clínica y ReTHUS del profesional (sin datos ni diagnósticos del paciente).</p>
                        <p class="meta mono" style="word-break: break-all;">{{ $verificationUrl }}</p>
                        <p class="meta mono">SHA-256: {{ $token->document_hash_sha256 }}</p>
                    </td>
                    <td style="width: 26%; text-align: right;" aria-label="Código QR de verificación documental">
                        @if ($isPdfRender ?? false)
                            <img src="{{ $qrDataUri }}" width="116" height="116" alt="Código QR de verificación" />
                        @else
                            {!! $qrSvg !!}
                        @endif
                    </td>
                </tr>
            </table>

            @if (! ($isPdfRender ?? false))
                <div class="no-print" style="margin-top: 16px;">
                    <button type="button" onclick="window.print()" style="padding: 8px 14px; border: 2px solid #1C1008; background: #C2410C; color: #FFFFFF; font-weight: 700; cursor: pointer;">
                        Imprimir documento
                    </button>
                </div>
            @endif
        </div>
    </body>
</html>
