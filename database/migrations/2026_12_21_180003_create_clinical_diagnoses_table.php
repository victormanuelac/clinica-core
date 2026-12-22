<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_diagnoses', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();
            $table->foreignId('diagnosis_code_id')->nullable()->constrained('diagnosis_codes')->nullOnDelete();
            $table->string('diagnosis_role', 24)->default('principal');
            $table->string('confirmation_type', 4)->default('01');
            $table->string('system', 10)->default('cie10');
            $table->string('code', 16);
            $table->string('description', 255);
            $table->timestamps();

            $table->index(['tenant_id', 'encounter_id', 'diagnosis_role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_diagnoses');
    }
};
