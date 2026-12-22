<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_procedures', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();
            $table->foreignId('cups_procedure_id')->nullable()->constrained('cups_procedures')->nullOnDelete();
            $table->string('cups_code', 16);
            $table->string('description', 255);
            $table->string('service_group_code', 4)->default('01');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_value', 14, 2)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'encounter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_procedures');
    }
};
