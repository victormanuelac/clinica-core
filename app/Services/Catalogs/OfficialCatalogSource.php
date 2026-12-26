<?php

declare(strict_types=1);

namespace App\Services\Catalogs;

use App\Enums\DiagnosisSystem;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Descarga los catálogos normativos de su fuente oficial y los traduce a las
 * columnas locales. No escribe en la base de datos.
 */
readonly class OfficialCatalogSource
{
    public const array CATALOGS = ['cie10', 'cie11', 'cups', 'medication'];

    public function __construct(
        private SisproReferenceTableClient $sispro,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(string $catalog): array
    {
        return match ($catalog) {
            'cie10' => $this->cie10(),
            'cie11' => $this->cie11(),
            'cups' => $this->cups(),
            'medication' => $this->medications(),
            default => throw new InvalidArgumentException('Catálogo inválido: '.$catalog),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cie10(): array
    {
        $rows = [];

        foreach ($this->sispro->fetch('CIE10') as $row) {
            // El encabezado de SISPRO está corrido una columna: el capítulo es la que trae el rango «(A00-B99)».
            $chapter = array_find($row, static fn (string $value): bool => preg_match('/\([A-Z]\d{2}-[A-Z]\d{2}\)$/', $value) === 1);
            $rows[] = [
                'system' => DiagnosisSystem::Cie10->value,
                'code' => $row[1],
                'description' => mb_substr($row[2], 0, 500),
                'chapter' => $chapter !== null ? mb_substr($chapter, 0, 120) : null,
                'is_active' => $row[4] === 'SI',
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cups(): array
    {
        $rows = [];

        foreach ($this->sispro->fetch('CUPSRips') as $row) {
            // El RIPS exige seis caracteres; la tabla trae unos pocos códigos que perdieron el cero inicial.
            if (preg_match('/^[0-9A-Z]{6}$/', $row[1]) !== 1) {
                continue;
            }

            $rows[] = [
                'code' => $row[1],
                'description' => mb_substr($row[2], 0, 500),
                'group_code' => $this->cupsGroup($row[1], $row[2], $row[3], $row[8]),
                'is_active' => $row[4] === 'SI',
            ];
        }

        return $rows;
    }

    /**
     * Grupo de servicios (01 consulta externa, 02 apoyo diagnóstico, 04 quirúrgico) o,
     * si SISPRO lo reporta en el archivo «AT», el tipo de otro servicio (OS01 a OS05).
     */
    private function cupsGroup(string $code, string $name, string $section, string $ripsFile): string
    {
        if ($ripsFile === 'AT') {
            return match (true) {
                preg_match('/TRASLADO|TRANSPORTE/', $name) === 1 && ! str_contains($name, 'SIN TRASLADO') => 'OS02',
                preg_match('/INTERNACION|DERECHOS DE SALA/', $name) === 1 => 'OS03',
                default => 'OS04',
            };
        }

        return match (true) {
            $ripsFile === 'AC' => '01',
            str_contains($section, 'SECCION 00') => '04',
            preg_match('/^(8[78]|9[0-5]|89[1-9])/', $code) === 1 => '02',
            default => '01',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cie11(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cie11');

        if ($path === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal de CIE-11.');
        }

        try {
            Http::timeout((int) config('official_catalogs.timeout_seconds'))
                ->retry(3, 2000)
                ->sink($path)
                ->get((string) config('official_catalogs.cie11_url'))
                ->throw();

            return $this->parseCie11($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseCie11(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('La OMS no devolvió un archivo ZIP válido de CIE-11.');
        }

        $stream = false;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (str_starts_with($name, 'SimpleTabulation') && str_ends_with($name, '.txt')) {
                $stream = $zip->getStream($name);
            }
        }

        if ($stream === false) {
            throw new RuntimeException('El archivo de CIE-11 no trae la tabulación en texto.');
        }

        $header = fgetcsv($stream, null, "\t", '"', '');
        $columns = array_flip(array_map(static fn (?string $name): string => trim((string) $name, "\u{FEFF} "), $header !== false ? $header : []));

        foreach (['Code', 'Title', 'ClassKind', 'ChapterNo'] as $required) {
            if (! isset($columns[$required])) {
                throw new RuntimeException('La tabulación de CIE-11 cambió: falta la columna '.$required.'.');
            }
        }

        $rows = [];
        $chapters = [];

        while (($line = fgetcsv($stream, null, "\t", '"', '')) !== false) {
            $chapter = (string) ($line[$columns['ChapterNo']] ?? '');
            // Los guiones marcan la profundidad en el árbol; la nota inglesa avisa de traducción sin revisar.
            $title = trim(str_replace('[possible translation]', '', ltrim((string) ($line[$columns['Title']] ?? ''), '- ')));

            if (($line[$columns['ClassKind']] ?? '') === 'chapter' || ($line[$columns['ClassKind']] ?? '') === 'Chapter') {
                $chapters[$chapter] = $title;
            }

            $code = trim((string) ($line[$columns['Code']] ?? ''));

            // V (funcionamiento) y X (códigos de extensión) no son diagnósticos.
            if ($code === '' || $title === '' || ! ctype_digit($chapter)) {
                continue;
            }

            $rows[] = [
                'system' => DiagnosisSystem::Cie11->value,
                'code' => mb_substr($code, 0, 16),
                'description' => mb_substr($title, 0, 500),
                'chapter' => isset($chapters[$chapter]) ? mb_substr($chapters[$chapter], 0, 120) : null,
                'is_active' => true,
            ];
        }

        fclose($stream);
        $zip->close();

        return $rows;
    }

    /**
     * INVIMA publica una fila por principio activo y por rol (fabricante, importador…);
     * aquí se agrupan en una sola por CUM.
     *
     * @return list<array<string, mixed>>
     */
    private function medications(): array
    {
        /** @var array<string, array{product: string, form: string, components: array<string, string>}> $grouped */
        $grouped = [];
        $size = (int) config('official_catalogs.invima_page_size');

        foreach ((array) config('official_catalogs.invima_datasets') as $dataset) {
            for ($offset = 0; ; $offset += $size) {
                $page = Http::timeout((int) config('official_catalogs.timeout_seconds'))
                    ->retry(3, 1000)
                    ->acceptJson()
                    ->get(sprintf((string) config('official_catalogs.invima_url'), $dataset), [
                        '$select' => 'expedientecum,consecutivocum,producto,principioactivo,cantidad,unidadmedida,formafarmaceutica,cantidadcum',
                        '$where' => "estadocum='Activo' AND muestramedica='No'",
                        '$order' => ':id',
                        '$limit' => $size,
                        '$offset' => $offset,
                    ])
                    ->throw()
                    ->json();

                if (! is_array($page)) {
                    throw new RuntimeException('INVIMA no devolvió una lista de medicamentos.');
                }

                foreach ($page as $item) {
                    $file = trim((string) ($item['expedientecum'] ?? ''));
                    $sequence = trim((string) ($item['consecutivocum'] ?? ''));
                    $ingredient = $this->clean($item['principioactivo'] ?? '');

                    if ($file === '' || $sequence === '' || $ingredient === '') {
                        continue;
                    }

                    // Formato del Documento Técnico 1: expediente-consecutivo, sin ceros de relleno («44405-3»).
                    $code = $file.'-'.$sequence;
                    $amount = $this->clean($item['cantidadcum'] ?? '');
                    $grouped[$code] ??= [
                        'product' => $this->clean($item['producto'] ?? '').($amount !== '' ? ' x '.$amount : ''),
                        'form' => $this->clean($item['formafarmaceutica'] ?? ''),
                        'components' => [],
                    ];
                    $grouped[$code]['components'][$ingredient] = trim($this->clean($item['cantidad'] ?? '').' '.$this->clean($item['unidadmedida'] ?? ''));
                }

                if (count($page) < $size) {
                    break;
                }
            }
        }

        $rows = [];

        foreach ($grouped as $code => $medication) {
            ksort($medication['components']);
            $concentration = implode(' + ', array_filter($medication['components']));
            $rows[] = [
                'cum_code' => mb_substr((string) $code, 0, 32),
                'dci_name' => mb_substr(implode(' + ', array_keys($medication['components'])), 0, 255),
                'product_name' => mb_substr($medication['product'], 0, 200),
                'concentration' => $concentration !== '' ? mb_substr($concentration, 0, 80) : null,
                'pharmaceutical_form' => $medication['form'] !== '' ? mb_substr($medication['form'], 0, 80) : null,
                'unit_measure' => $this->dispenseUnit($medication['form']),
                'is_active' => true,
            ];
        }

        return $rows;
    }

    private function clean(mixed $value): string
    {
        return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value), " *\t") : '';
    }

    /**
     * Solo cuando la forma farmacéutica determina la unidad. Un inyectable puede venir
     * en ampolla, vial o jeringa: ahí la elige el médico.
     */
    private function dispenseUnit(string $form): ?string
    {
        return match (true) {
            preg_match('/^(TABLETA|COMPRIMIDO|GRAGEA)/u', $form) === 1 => 'TAB',
            preg_match('/^C[AÁ]PSULA/u', $form) === 1 => 'CAP',
            preg_match('/^(JARABE|(SOLUCI[OÓ]N|SUSPENSI[OÓ]N) (ORAL|OFT[AÁ]LMICA|[OÓ]TICA))/u', $form) === 1 => 'FCO',
            preg_match('/^(CREMA|UNG[UÜ]ENTO|GEL) /u', $form) === 1 => 'TUB',
            str_starts_with($form, 'AEROSOL') => 'INH',
            default => null,
        };
    }
}
