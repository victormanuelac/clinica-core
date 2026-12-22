<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_encounters', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('encounter_number', 32);
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('professional_id')->constrained('professionals')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('payer_contract_id')->nullable()->constrained('payer_contracts')->nullOnDelete();

            // Preparado arquitectónicamente para urgencias futuras sin refactorizar el modelo central
            $table->string('encounter_type', 24)->default('outpatient');
            $table->unsignedTinyInteger('triage_level')->nullable();
            $table->string('arrival_mode', 32)->nullable();
            $table->string('location_unit', 64)->nullable();

            // Campos normativos RIPS Res. 948/2026 capturados desde la consulta
            $table->string('attention_purpose_code', 4)->default('16');
            $table->string('external_cause_code', 4)->default('38');
            $table->string('modality_code', 4)->default('01');

            $table->string('status', 24)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('integrity_hash_sha256', 64)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'encounter_number']);
            $table->unique(['tenant_id', 'appointment_id']);
            $table->index(['tenant_id', 'patient_id', 'opened_at']);
            $table->index(['tenant_id', 'professional_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_encounters');
    }
};
