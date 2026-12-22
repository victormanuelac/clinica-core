<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Contracts\Rips\MuvClientInterface;
use App\Data\Rips\MuvSubmissionResult;
use App\Models\RipsTransmission;
use App\Models\Tenant;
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
        $token = (string) config('services.muv.token', '');
        $timeout = max(5, (int) config('services.muv.timeout_seconds', 20));

        if ($baseUrl === '') {
            throw new RuntimeException('La URL de la API Docker/pasarela MUV no está configurada.');
        }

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
                    'severity' => (string) ($item['severity'] ?? 'error'),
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
}
