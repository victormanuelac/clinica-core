<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rips_transmissions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('health_invoice_id')->nullable()->constrained('health_invoices')->nullOnDelete();
            $table->foreignId('encounter_id')->nullable()->constrained('clinical_encounters')->nullOnDelete();
            $table->string('operation_type', 32)->default('fev_rips');
            $table->string('rips_version', 32)->default('res_948_2026');
            $table->string('note_number', 40)->nullable();
            $table->string('json_storage_path', 255)->nullable();
            $table->string('json_sha256', 64)->nullable();
            $table->string('muv_status', 24)->default('pending');
            $table->string('cuv_code', 64)->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'muv_status', 'created_at'], 'rips_trans_tenant_status_idx');
            $table->index(['tenant_id', 'cuv_code'], 'rips_trans_tenant_cuv_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rips_transmissions');
    }
};
