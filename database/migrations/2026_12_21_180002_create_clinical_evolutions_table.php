<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_evolutions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();

            // Datos sensibles cifrados en reposo (Ley 1581 de 2012)
            $table->text('chief_complaint_encrypted')->nullable();
            $table->text('subjective_encrypted')->nullable();
            $table->text('objective_encrypted')->nullable();
            $table->text('analysis_encrypted')->nullable();
            $table->text('plan_encrypted')->nullable();
            $table->text('personal_history_encrypted')->nullable();
            $table->text('active_medications_encrypted')->nullable();
            $table->text('prescriptions_encrypted')->nullable();
            $table->text('orders_encrypted')->nullable();

            $table->json('vital_signs')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamp('last_autosaved_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'encounter_id']);
            $table->index(['tenant_id', 'is_locked']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_evolutions');
    }
};
