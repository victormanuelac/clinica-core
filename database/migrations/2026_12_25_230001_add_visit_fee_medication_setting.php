<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->boolean('visit_fee_includes_medications')->default(false)->after('timezone');
        });

        Schema::table('specialist_visit_settlements', function (Blueprint $table): void {
            // Regla aplicada en cada liquidación por porcentaje; null si no aplica o es anterior al ajuste.
            $table->boolean('includes_medications')->nullable()->after('fee_percentage');
        });
    }

    public function down(): void
    {
        Schema::table('specialist_visit_settlements', function (Blueprint $table): void {
            $table->dropColumn('includes_medications');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('visit_fee_includes_medications');
        });
    }
};
