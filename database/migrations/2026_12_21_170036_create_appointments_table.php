<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('appointment_code', 24);
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('professional_id')->constrained()->restrictOnDelete();
            $table->foreignId('visit_schedule_id')->nullable()->constrained('specialist_visit_schedules')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 24)->default('scheduled');
            $table->string('google_event_id')->nullable();
            $table->decimal('copay_amount', 14, 2)->default(0);
            $table->string('consulting_room', 64)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'appointment_code']);
            $table->index(['tenant_id', 'professional_id', 'starts_at'], 'appointments_tenant_prof_start_idx');
            $table->index(['tenant_id', 'visit_schedule_id', 'status'], 'appointments_tenant_visit_status_idx');
            $table->index(['tenant_id', 'patient_id', 'starts_at'], 'appointments_tenant_patient_start_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
