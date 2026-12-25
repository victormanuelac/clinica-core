<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Contracts\Rips\MuvClientInterface;
use App\Data\Rips\MuvSubmissionResult;
use App\Enums\RipsOperationType;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

readonly class HttpMuvClient implements MuvClientInterface
{
    public function submitPackage(
        Tenant $tenant,
        RipsTransmission $transmission,
        string $ripsJson,
        ?string $fevXml = null,
    ): MuvSubmissionResult {
        $baseUrl = rtrim((string) config('services.muv.base_url', ''), '/');
        $mode = strtolower(trim((string) config('services.muv.mode', 'gateway')));
        $token = (string) config('services.muv.token', '');
        $timeout = max(5, (int) config('services.muv.timeout_seconds', 20));

        if ($baseUrl === '') {
            throw new RuntimeException('La URL de la API Docker/pasarela MUV no está configurada.');
        }

        if ($mode === 'docker') {
            $response = $this->submitToSisproDocker($baseUrl, $token, $timeout, $tenant, $transmission, $ripsJson, $fevXml);
        } else {
            $request = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->timeout($timeout);

            if ($token !== '') {
                $request = $request->withToken($token);
            }

            $response = $request->post('/api/v1/rips/validar', [
                'nit_obligado' => $tenant->nit,
                'reps_code' => $tenant->reps_code,
                'operation_type' => $transmission->operation_type->value,
                'note_number' => $transmission->note_number,
                'rips_json' => json_decode($ripsJson, true),
                'fev_xml' => $fevXml,
            ]);
        }

        if ($response->serverError()) {
            throw new RuntimeException(sprintf(
                'Servicio MUV temporalmente no disponible (HTTP %d).',
                $response->status(),
            ));
        }

        if (! $response->successful() && $response->status() !== 422) {
            throw new RuntimeException(sprintf(
                'Error inesperado comunicándose con el MUV (HTTP %d).',
                $response->status(),
            ));
        }

        $validated = (bool) ($response->json('validated') ?? $response->json('ResultState') ?? false);
        $cuv = $response->json('cuv') ?? $response->json('CodigoUnicoValidacion');
        $rawErrors = $response->json('errors') ?? $response->json('ResultadosValidacion') ?? [];
        $errors = [];

        if (is_array($rawErrors)) {
            foreach ($rawErrors as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $errors[] = [
                    'rule_code' => (string) ($item['rule_code'] ?? $item['Codigo'] ?? 'MUV001'),
                    'severity' => $this->severity($item),
                    'field_path' => (string) ($item['field_path'] ?? $item['PathFuente'] ?? 'usuarios'),
                    'muv_message' => (string) ($item['muv_message'] ?? $item['Descripcion'] ?? 'Regla rechazada por MUV.'),
                ];
            }
        }

        return new MuvSubmissionResult(
            validated: $validated && is_string($cuv) && $cuv !== '',
            cuvCode: is_string($cuv) && $cuv !== '' ? $cuv : null,
            officialMessage: (string) ($response->json('message') ?? ($validated ? 'Validado en MUV' : 'Rechazado en MUV')),
            errors: $errors,
            ackPayloadJson: $response->body(),
        );
    }

    /**
     * El MUV clasifica cada resultado como RECHAZO (bloquea) o NOTIFICACION (informa).
     *
     * @param  array<array-key, mixed>  $item
     */
    private function severity(array $item): string
    {
        $value = $item['severity'] ?? null;

        if (is_string($value) && $value !== '') {
            return strtolower($value);
        }

        $class = $item['Clase'] ?? $item['clase'] ?? '';

        return is_string($class) && str_starts_with(strtoupper(trim($class)), 'NOTIFICACI') ? 'warning' : 'error';
    }

    private function submitToSisproDocker(
        string $baseUrl,
        string $token,
        int $timeout,
        Tenant $tenant,
        RipsTransmission $transmission,
        string $ripsJson,
        ?string $fevXml,
    ): Response {
        $bearer = $token;

        if ($bearer === '') {
            $sisproUser = (string) config('services.muv.sispro_user', '');
            $sisproPassword = (string) config('services.muv.sispro_password', '');

            if ($sisproUser === '' || $sisproPassword === '') {
                throw new RuntimeException('Faltan credenciales SISPRO (MUV_RIPS_SISPRO_USER / MUV_RIPS_SISPRO_PASSWORD) para autenticar el MUV Docker.');
            }

            $nitWithoutDv = preg_replace('/-\d+$/', '', trim($tenant->nit)) ?? trim($tenant->nit);
            $authResponse = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->timeout($timeout)
                ->post('/api/Auth/LoginSISPRO', [
                    'persona' => [
                        'identificacion' => [
                            'tipo' => 'CC',
                            'numero' => $sisproUser,
                        ],
                    ],
                    'clave' => $sisproPassword,
                    'nit' => $nitWithoutDv,
                ]);

            if (! $authResponse->successful()) {
                throw new RuntimeException(sprintf(
                    'Error autenticando contra MUV Docker SISPRO (HTTP %d).',
                    $authResponse->status(),
                ));
            }

            $resolvedToken = $authResponse->json('token') ?? $authResponse->json('Token');

            if (! is_string($resolvedToken) || $resolvedToken === '') {
                throw new RuntimeException('MUV Docker SISPRO no retornó un token JWT válido.');
            }

            $bearer = $resolvedToken;
        }

        $endpoint = match ($transmission->operation_type) {
            RipsOperationType::RipsSinFactura => '/api/PaquetesFevRips/CargarRipsSinFactura',
            RipsOperationType::NotaAjuste => '/api/PaquetesFevRips/CargarNotaAjuste',
            RipsOperationType::NotaCredito => '/api/PaquetesFevRips/CargarNC',
            RipsOperationType::NotaDebito => '/api/PaquetesFevRips/CargarND',
            default => '/api/PaquetesFevRips/CargarFevRips',
        };

        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->withToken($bearer)
            ->timeout($timeout)
            ->post($endpoint, [
                'rips' => json_decode($ripsJson, true),
                'xmlFevFile' => $fevXml !== null && $fevXml !== '' ? base64_encode($fevXml) : null,
            ]);
    }
}
