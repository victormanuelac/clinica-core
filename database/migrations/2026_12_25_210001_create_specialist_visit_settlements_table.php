<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialist_visit_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('specialist_visit_schedule_id')
                ->constrained(indexName: 'visit_settlements_schedule_fk')
                ->restrictOnDelete();
            $table->date('visit_date');
            $table->string('basis', 20);
            $table->unsignedInteger('attended_appointments_count')->default(0);
            $table->decimal('base_amount', 14, 2)->nullable();
            $table->decimal('fee_percentage', 5, 2)->nullable();
            $table->decimal('amount', 14, 2);
            $table->foreignId('settled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at');
            $table->string('fluvia_payable_id', 128)->nullable();
            $table->timestamps();

            // Una fecha de visita se paga una sola vez.
            $table->unique(['specialist_visit_schedule_id', 'visit_date'], 'visit_settlements_schedule_date_unique');
            $table->index(['tenant_id', 'visit_date'], 'visit_settlements_tenant_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('specialist_visit_settlements');
    }
};
