<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * En producción se siembran únicamente catálogos normativos globales;
     * jamás usuarios con contraseñas conocidas ni datos ficticios.
     */
    public function run(): void
    {
        $this->call([
            NormativeCatalogsSeeder::class,
            SaasPlansSeeder::class,
            HelpArticlesSeeder::class,
        ]);

        if (! app()->isProduction()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
