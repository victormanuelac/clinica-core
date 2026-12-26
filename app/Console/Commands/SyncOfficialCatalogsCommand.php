<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Catalogs\SyncOfficialCatalogAction;
use App\Services\Catalogs\OfficialCatalogSource;
use Illuminate\Console\Command;
use Throwable;

class SyncOfficialCatalogsCommand extends Command
{
    protected $signature = 'clinica:sync-official-catalogs
        {catalog?* : cie10, cie11, cups o medication; sin argumento, todos}
        {--dry-run : Descarga y compara sin escribir en la base de datos}';

    protected $description = 'Descarga CIE-10 y CUPS (SISPRO), CIE-11 (OMS) y CUM (INVIMA) y deja los catálogos locales iguales a los oficiales.';

    public function handle(SyncOfficialCatalogAction $sync): int
    {
        /** @var list<string> $requested */
        $requested = (array) $this->argument('catalog');
        $catalogs = $requested !== [] ? array_map(strtolower(...), $requested) : OfficialCatalogSource::CATALOGS;

        if (array_diff($catalogs, OfficialCatalogSource::CATALOGS) !== []) {
            $this->error('Catálogo inválido. Use: '.implode(', ', OfficialCatalogSource::CATALOGS).'.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $failed = false;

        foreach ($catalogs as $catalog) {
            try {
                $result = $sync->handle($catalog, $dryRun);
                $this->info(sprintf(
                    '%s%s: %d vigentes, %d nuevos, %d inactivados.',
                    $dryRun ? '[simulación] ' : '',
                    strtoupper($catalog),
                    $result['active'],
                    $result['created'],
                    $result['deactivated'],
                ));
            } catch (Throwable $exception) {
                // Una fuente caída no impide actualizar las demás.
                $failed = true;
                $this->error(strtoupper($catalog).': '.$exception->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
