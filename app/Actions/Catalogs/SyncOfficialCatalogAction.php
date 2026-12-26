<?php

declare(strict_types=1);

namespace App\Actions\Catalogs;

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Services\Catalogs\OfficialCatalogSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

readonly class SyncOfficialCatalogAction
{
    private const int CHUNK = 500;

    public function __construct(
        private OfficialCatalogSource $source,
    ) {}

    /**
     * Deja el catálogo local igual al oficial. Lo que ya no está vigente se inactiva,
     * nunca se borra: hay historias clínicas y tarifas que lo citan.
     *
     * @return array{active: int, created: int, deactivated: int}
     */
    public function handle(string $catalog, bool $dryRun = false): array
    {
        $rows = $this->source->rows($catalog);
        $key = $catalog === 'medication' ? 'cum_code' : 'code';
        $official = [];

        foreach ($rows as $row) {
            $official[(string) $row[$key]] = (bool) $row['is_active'];
        }

        $active = count(array_filter($official));
        $minimum = (int) config('official_catalogs.minimum.'.$catalog);

        if ($active < $minimum) {
            throw new RuntimeException(sprintf('La fuente oficial de %s entregó %d códigos vigentes y se esperaban al menos %d. No se cambió nada.', $catalog, $active, $minimum));
        }

        $local = $this->query($catalog)->pluck('is_active', $key)->all();
        $created = count(array_diff_key($official, $local));
        $retired = array_keys(array_filter(
            $local,
            static fn (mixed $isActive, int|string $code): bool => (bool) $isActive && ! ($official[$code] ?? false),
            ARRAY_FILTER_USE_BOTH,
        ));
        $result = ['active' => $active, 'created' => $created, 'deactivated' => count($retired)];

        if ($dryRun) {
            return $result;
        }

        DB::transaction(function () use ($catalog, $rows, $key, $retired): void {
            [$unique, $update] = match ($catalog) {
                'cups' => [['code'], ['description', 'is_active']],
                'medication' => [['cum_code'], ['dci_name', 'product_name', 'concentration', 'pharmaceutical_form', 'unit_measure', 'is_active']],
                default => [['system', 'code'], ['description', 'chapter', 'is_active']],
            };

            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                $this->query($catalog)->upsert($chunk, $unique, $update);
            }

            foreach (array_chunk($retired, self::CHUNK) as $chunk) {
                $this->query($catalog)
                    ->whereIn($key, array_map(strval(...), $chunk))
                    ->update(['is_active' => false]);
            }
        });

        Log::info('Catálogo oficial sincronizado.', ['catalog' => $catalog, ...$result]);

        return $result;
    }

    /**
     * @return Builder<covariant Model>
     */
    private function query(string $catalog): Builder
    {
        return match ($catalog) {
            'cups' => CupsProcedure::query(),
            'medication' => MedicationCode::query(),
            default => DiagnosisCode::query()->where('system', DiagnosisSystem::from($catalog)->value),
        };
    }
}
