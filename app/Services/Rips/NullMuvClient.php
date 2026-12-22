<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Contracts\Rips\MuvClientInterface;
use App\Data\Rips\MuvSubmissionResult;
use App\Enums\RipsOperationType;
use App\Models\RipsTransmission;
use App\Models\Tenant;

readonly class NullMuvClient implements MuvClientInterface
{
    public function submitPackage(
        Tenant $tenant,
        RipsTransmission $transmission,
        string $ripsJson,
        ?string $fevXml = null,
    ): MuvSubmissionResult {
        $decoded = json_decode($ripsJson, true);
        $errors = [];

        if (! is_array($decoded)) {
            $errors[] = [
                'rule_code' => 'MUV001',
                'severity' => 'error',
                'field_path' => 'usuarios',
                'muv_message' => 'El JSON RIPS no tiene estructura válida.',
            ];
        } else {
            if ($transmission->operation_type === RipsOperationType::FevRips && ($fevXml === null || trim($fevXml) === '')) {
                $errors[] = [
                    'rule_code' => 'FEV001',
                    'severity' => 'error',
                    'field_path' => 'numFactura',
                    'muv_message' => 'Falta el XML FEV con Anexo Sector Salud para validar conjuntamente con RIPS.',
                ];
            }

            $consultation = $decoded['usuarios'][0]['servicios']['consultas'][0] ?? null;

            if (! is_array($consultation) || empty($consultation['codDiagnosticoPrincipal'])) {
                $errors[] = [
                    'rule_code' => 'RVC010',
                    'severity' => 'error',
                    'field_path' => 'usuarios[0].servicios.consultas[0].codDiagnosticoPrincipal',
                    'muv_message' => 'Diagnóstico principal CIE-10 faltante en el nodo de consultas.',
                ];
            }

            if (is_array($consultation) && empty($consultation['codPrestador'])) {
                $errors[] = [
                    'rule_code' => 'RVC001',
                    'severity' => 'error',
                    'field_path' => 'usuarios[0].servicios.consultas[0].codPrestador',
                    'muv_message' => 'Código REPS del prestador vacío.',
                ];
            }
        }

        if ($errors !== []) {
            return new MuvSubmissionResult(
                validated: false,
                cuvCode: null,
                officialMessage: 'Paquete rechazado por validación estructural en sandbox MUV.',
                errors: $errors,
            );
        }

        $cuvCode = 'CUV-948-'.strtoupper(substr(hash('sha256', $transmission->uuid.'|'.($transmission->json_sha256 ?? '')), 0, 14));
        $ackJson = json_encode([
            'resultadoValidacion' => true,
            'codigoUnicoValidacion' => $cuvCode,
            'fechaValidacion' => now()->utc()->toIso8601String(),
            'numFactura' => $decoded['numFactura'] ?? null,
            'tipoNota' => $transmission->operation_type->tipoNotaCode(),
            'numNota' => $transmission->note_number,
            'sha256Rips' => $transmission->json_sha256,
            'origen' => 'muv_sandbox_local',
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return new MuvSubmissionResult(
            validated: true,
            cuvCode: $cuvCode,
            officialMessage: 'Validación conjunta FEV-RIPS aprobada en entorno de pruebas MUV.',
            errors: [],
            ackPayloadJson: $ackJson,
        );
    }
}
