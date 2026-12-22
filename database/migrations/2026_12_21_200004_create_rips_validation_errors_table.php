<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rips_validation_errors', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('rips_transmission_id')->constrained('rips_transmissions')->cascadeOnDelete();
            $table->string('rule_code', 32);
            $table->string('severity', 16)->default('error');
            $table->string('field_path', 160);
            $table->text('muv_message');
            $table->text('friendly_hint');
            $table->boolean('is_resolved')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'rips_transmission_id', 'is_resolved'], 'rips_err_tenant_trans_res_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rips_validation_errors');
    }
};
