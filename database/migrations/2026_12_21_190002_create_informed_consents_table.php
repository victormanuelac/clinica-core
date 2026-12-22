<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('informed_consents', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('professional_id')->constrained('professionals')->restrictOnDelete();
            $table->string('procedure_name', 255);
            $table->text('consent_content_encrypted');
            $table->text('signer_name_encrypted');
            $table->boolean('accepted_by_patient')->default(true);
            $table->timestamp('signed_at');
            $table->string('integrity_hash_sha256', 64);
            $table->string('storage_path', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'encounter_id']);
            $table->index(['tenant_id', 'patient_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('informed_consents');
    }
};
