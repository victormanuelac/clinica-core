<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medication_codes', function (Blueprint $table): void {
            $table->string('product_name', 200)->nullable()->after('dci_name');
        });

        // El catálogo de muestra tenía estos códigos con el nombre y el servicio de otra especialidad.
        foreach ([
            ['890278', '339', 'Consulta de primera vez por especialista en oncología'],
            ['890238', '308', 'Consulta de primera vez por especialista en cirugía pediátrica'],
        ] as [$code, $wrongService, $description]) {
            DB::table('cups_procedures')
                ->where('code', $code)
                ->where('service_code', $wrongService)
                ->update(['description' => $description, 'service_code' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('medication_codes', function (Blueprint $table): void {
            $table->dropColumn('product_name');
        });
    }
};
