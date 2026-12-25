<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Códigos que el formulario anterior rotulaba distinto a la tabla oficial SISPRO.
     */
    private const array PURPOSES = ['10' => '25', '11' => '27', '15' => '12', '44' => '11'];

    private const array CAUSES = ['22' => '23', '25' => '26'];

    public function up(): void
    {
        // El valor por defecto de zona (02 = urbana) lo define el modelo Patient: cambiar la columna reconstruye la tabla en SQLite.
        Schema::table('patients', function (Blueprint $table): void {
            $table->string('residence_country_code', 3)->default('170')->after('zone_code');
            $table->string('origin_country_code', 3)->nullable()->after('residence_country_code');
        });

        Schema::table('professionals', function (Blueprint $table): void {
            $table->string('service_code', 4)->nullable()->after('specialty');
        });

        Schema::table('cups_procedures', function (Blueprint $table): void {
            $table->string('service_code', 4)->nullable()->after('group_code');
        });

        Schema::table('clinical_procedures', function (Blueprint $table): void {
            $table->string('service_code', 4)->nullable()->after('service_group_code');
        });

        Schema::table('clinical_encounters', function (Blueprint $table): void {
            $table->string('user_type_code', 2)->nullable()->after('external_cause_code');
            $table->boolean('disability_issued')->default(false)->after('user_type_code');
        });

        $this->swapZones();

        // Solo atenciones abiertas: las cerradas son inmutables.
        $this->remapOpenEncounters('attention_purpose_code', self::PURPOSES);
        $this->remapOpenEncounters('external_cause_code', self::CAUSES);
    }

    public function down(): void
    {
        $this->swapZones();

        Schema::table('clinical_encounters', function (Blueprint $table): void {
            $table->dropColumn(['user_type_code', 'disability_issued']);
        });

        Schema::table('clinical_procedures', function (Blueprint $table): void {
            $table->dropColumn('service_code');
        });

        Schema::table('cups_procedures', function (Blueprint $table): void {
            $table->dropColumn('service_code');
        });

        Schema::table('professionals', function (Blueprint $table): void {
            $table->dropColumn('service_code');
        });

        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn(['residence_country_code', 'origin_country_code']);
        });
    }

    /**
     * El formulario guardaba 01 = urbana y 02 = rural; ZonaVersion2 define lo contrario.
     */
    private function swapZones(): void
    {
        DB::table('patients')
            ->whereIn('zone_code', ['01', '02'])
            ->update(['zone_code' => DB::raw("CASE zone_code WHEN '01' THEN '02' ELSE '01' END")]);
    }

    /**
     * @param  array<int|string, string>  $map
     */
    private function remapOpenEncounters(string $column, array $map): void
    {
        // El orden de los mapas evita remapear dos veces un código (11 → 27 va antes de 44 → 11).
        foreach ($map as $from => $to) {
            DB::table('clinical_encounters')
                ->where('status', 'open')
                ->where($column, (string) $from)
                ->update([$column => $to]);
        }
    }
};
