<?php

declare(strict_types=1);

namespace App\Actions\Catalogs;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\DiagnosisSystem;
use App\Enums\LandlordAuditAction;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\User;
use Illuminate\Validation\ValidationException;

readonly class ImportNormativeCatalogAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Importa de forma idempotente catálogos CIE-10, CIE-11, CUPS o Medicamentos CUM desde contenido CSV o JSON.
     *
     * @return array{imported: int, skipped: int}
     */
    public function handle(string $catalog, string $rawContent, string $format, ?User $actor = null): array
    {
        $catalog = strtolower(trim($catalog));

        if (! in_array($catalog, ['cie10', 'cie11', 'cups', 'medication'], true)) {
            throw ValidationException::withMessages([
                'importCatalog' => 'Catálogo inválido. Use cie10, cie11, cups o medication.',
            ]);
        }

        $rows = strtolower(trim($format)) === 'json'
            ? $this->parseJson($rawContent)
            : $this->parseCsv($rawContent);

        $imported = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $code = strtoupper(trim((string) ($row['code'] ?? $row['cum_code'] ?? $row['codigo'] ?? '')));
            $description = trim((string) ($row['description'] ?? $row['dci_name'] ?? $row['descripcion'] ?? ''));

            if ($code === '' || $description === '') {
                $skipped++;

                continue;
            }

            if ($catalog === 'cups') {
                $service = trim((string) ($row['service_code'] ?? $row['servicio'] ?? ''));
                $group = trim((string) ($row['group_code'] ?? $row['grupo'] ?? '01')) ?: '01';
                CupsProcedure::query()->updateOrCreate(
                    ['code' => mb_substr($code, 0, 16)],
                    [
                        'description' => mb_substr($description, 0, 500),
                        'group_code' => mb_substr($group, 0, 32),
                        // Sin columna de servicio se conserva el asignado antes.
                        ...($service !== '' ? ['service_code' => mb_substr($service, 0, 4)] : []),
                        'is_active' => true,
                    ],
                );
            } elseif ($catalog === 'medication') {
                $ium = trim((string) ($row['ium_code'] ?? ''));
                $conc = trim((string) ($row['concentration'] ?? ''));
                $form = trim((string) ($row['pharmaceutical_form'] ?? ''));
                $unit = trim((string) ($row['unit_measure'] ?? ''));

                MedicationCode::query()->updateOrCreate(
                    ['cum_code' => mb_substr($code, 0, 32)],
                    [
                        'ium_code' => $ium !== '' ? mb_substr(strtoupper($ium), 0, 32) : null,
                        'dci_name' => mb_substr($description, 0, 255),
                        'concentration' => $conc !== '' ? mb_substr($conc, 0, 80) : null,
                        'pharmaceutical_form' => $form !== '' ? mb_substr($form, 0, 120) : null,
                        'unit_measure' => $unit !== '' ? mb_substr(strtoupper($unit), 0, 32) : null,
                        'is_active' => true,
                    ],
                );
            } else {
                $chapter = trim((string) ($row['chapter'] ?? $row['capitulo'] ?? ''));
                DiagnosisCode::query()->updateOrCreate(
                    ['system' => DiagnosisSystem::from($catalog)->value, 'code' => mb_substr($code, 0, 16)],
                    [
                        'description' => mb_substr($description, 0, 500),
                        'chapter' => $chapter !== '' ? mb_substr($chapter, 0, 120) : null,
                        'is_active' => true,
                    ],
                );
            }

            $imported++;
        }

        if ($actor instanceof User) {
            $this->auditLog->handle(
                action: LandlordAuditAction::CatalogImport,
                auditable: 'normative_catalog',
                actor: $actor,
                metadata: [
                    'catalog' => $catalog,
                    'format' => strtolower(trim($format)),
                    'imported' => $imported,
                    'skipped' => $skipped,
                ],
                auditableId: $catalog,
            );
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseJson(string $rawContent): array
    {
        $decoded = json_decode($rawContent, true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'importPayload' => 'El contenido JSON no es válido.',
            ]);
        }

        /** @var array<int, array<string, mixed>> $rows */
        $rows = array_values(array_filter($decoded, is_array(...)));

        return $rows;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function parseCsv(string $rawContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawContent));

        if (! is_array($lines) || count($lines) < 2) {
            throw ValidationException::withMessages([
                'importPayload' => 'El CSV debe incluir encabezado y al menos una fila de datos.',
            ]);
        }

        $header = array_map(
            static fn (mixed $col): string => strtolower(trim((string) $col)),
            str_getcsv((string) array_shift($lines), ',', '"', '\\'),
        );

        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $values = str_getcsv($line, ',', '"', '\\');
            $assoc = [];

            foreach ($header as $idx => $key) {
                if ($key !== '') {
                    $assoc[$key] = trim((string) ($values[$idx] ?? ''));
                }
            }

            $rows[] = $assoc;
        }

        return $rows;
    }
}
