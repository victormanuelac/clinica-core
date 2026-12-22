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
        Schema::create('specialist_visit_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('professional_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->json('recurrence_rule')->nullable();
            $table->unsignedInteger('max_slots');
            $table->unsignedSmallInteger('slot_duration_minutes')->default(20);
            $table->string('status', 20)->default('draft');
            $table->string('consulting_room', 64)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'professional_id', 'status'], 'visit_schedules_tenant_prof_status_idx');
            $table->index(['tenant_id', 'start_date', 'status'], 'visit_schedules_tenant_date_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('specialist_visit_schedules');
    }
};
