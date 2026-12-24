<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payer_contract_tariffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('payer_contract_id')->constrained('payer_contracts')->cascadeOnDelete();
            $table->string('cups_code', 16);
            $table->string('tariff_scheme', 24)->default('convenio');
            $table->decimal('unit_value', 14, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'payer_contract_id', 'cups_code'], 'payer_contract_tariffs_unique');
            $table->index(['tenant_id', 'cups_code', 'is_active'], 'payer_contract_tariffs_lookup_idx');
        });

        Schema::create('medication_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('cum_code', 32)->unique();
            $table->string('ium_code', 32)->nullable()->index();
            $table->string('dci_name', 255);
            $table->string('concentration', 80)->nullable();
            $table->string('pharmaceutical_form', 80)->nullable();
            $table->string('unit_measure', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'dci_name'], 'medication_codes_active_dci_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_codes');
        Schema::dropIfExists('payer_contract_tariffs');
    }
};
