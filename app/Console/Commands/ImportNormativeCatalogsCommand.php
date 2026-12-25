<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use Illuminate\Console\Command;

class ImportNormativeCatalogsCommand extends Command
{
    protected $signature = 'clinica:import-catalogs
        {type : Tipo de catálogo: cie10, cie11, cups o medication}
        {file : Ruta absoluta o relativa a un archivo CSV o JSON}';

    protected $description = 'Importa de forma idempotente catálogos oficiales CIE-10, CIE-11, CUPS o CUM/IUM (medication) desde CSV o JSON.';

    public function handle(): int
    {
        $type = strtolower(trim((string) $this->argument('type')));
        $file = (string) $this->argument('file');

        if (! in_array($type, ['cie10', 'cie11', 'cups', 'medication'], true)) {
            $this->error('Tipo de catálogo inválido. Use: cie10, cie11, cups o medication.');

            return self::FAILURE;
        }

        if (! is_file($file) || ! is_readable($file)) {
            $this->error('No se pudo leer el archivo indicado: '.$file);

            return self::FAILURE;
        }

        $rows = str_ends_with(strtolower($file), '.json')
            ? $this->parseJsonFile($file)
            : $this->parseCsvFile($file);

        if ($rows === []) {
            $this->warn('El archivo no contiene registros válidos para importar.');

            return self::SUCCESS;
        }

        $imported = 0;

        if ($type === 'cups') {
            foreach ($rows as $row) {
                $code = strtoupper(trim((string) ($row['code'] ?? '')));
                $description = trim((string) ($row['description'] ?? ''));

                if ($code === '' || $description === '') {
                    continue;
                }

                CupsProcedure::query()->updateOrCreate(
                    ['code' => $code],
                    [
                        'description' => mb_substr($description, 0, 500),
                        'group_code' => isset($row['group_code']) && trim((string) $row['group_code']) !== ''
                            ? mb_substr(trim((string) $row['group_code']), 0, 32)
                            : '01',
                        ...(trim((string) ($row['service_code'] ?? '')) !== ''
                            ? ['service_code' => mb_substr(trim((string) $row['service_code']), 0, 4)]
                            : []),
                        'is_active' => true,
                    ],
                );
                $imported++;
            }
        } elseif ($type === 'medication') {
            foreach ($rows as $row) {
                $cumCode = strtoupper(trim((string) ($row['cum_code'] ?? $row['code'] ?? '')));
                $dciName = trim((string) ($row['dci_name'] ?? $row['description'] ?? ''));

                if ($cumCode === '' || $dciName === '') {
                    continue;
                }

                $iumCode = strtoupper(trim((string) ($row['ium_code'] ?? '')));
                $concentration = trim((string) ($row['concentration'] ?? ''));
                $form = trim((string) ($row['pharmaceutical_form'] ?? ''));
                $unit = strtoupper(trim((string) ($row['unit_measure'] ?? '')));

                MedicationCode::query()->updateOrCreate(
                    ['cum_code' => mb_substr($cumCode, 0, 32)],
                    [
                        'ium_code' => $iumCode !== '' ? mb_substr($iumCode, 0, 32) : null,
                        'dci_name' => mb_substr($dciName, 0, 255),
                        'concentration' => $concentration !== '' ? mb_substr($concentration, 0, 80) : null,
                        'pharmaceutical_form' => $form !== '' ? mb_substr($form, 0, 120) : null,
                        'unit_measure' => $unit !== '' ? mb_substr($unit, 0, 32) : null,
                        'is_active' => true,
                    ],
                );
                $imported++;
            }
        } else {
            $system = DiagnosisSystem::from($type);

            foreach ($rows as $row) {
                $code = strtoupper(trim((string) ($row['code'] ?? '')));
                $description = trim((string) ($row['description'] ?? ''));

                if ($code === '' || $description === '') {
                    continue;
                }

                DiagnosisCode::query()->updateOrCreate(
                    ['system' => $system->value, 'code' => $code],
                    [
                        'description' => mb_substr($description, 0, 500),
                        'chapter' => isset($row['chapter']) && trim((string) $row['chapter']) !== ''
                            ? mb_substr(trim((string) $row['chapter']), 0, 120)
                            : null,
                        'is_active' => true,
                    ],
                );
                $imported++;
            }
        }

        $this->info(sprintf('Importación completada (%s): %d registro(s) sincronizados.', strtoupper($type), $imported));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseJsonFile(string $file): array
    {
        $raw = file_get_contents($file);

        if ($raw === false) {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, static fn (mixed $item): bool => is_array($item)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseCsvFile(string $file): array
    {
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return [];
        }

        $headers = fgetcsv($handle);

        if (! is_array($headers)) {
            fclose($handle);

            return [];
        }

        $normalizedHeaders = array_map(static fn (mixed $h): string => strtolower(trim((string) $h)), $headers);
        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            $row = [];

            foreach ($normalizedHeaders as $idx => $key) {
                if ($key !== '') {
                    $row[$key] = $values[$idx] ?? null;
                }
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        fclose($handle);

        return $rows;
    }
}
