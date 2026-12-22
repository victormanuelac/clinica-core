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
        Schema::create('payer_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('payer_nit', 32);
            $table->string('payer_name');
            $table->string('payer_code_eps', 20)->nullable();
            $table->string('cucon_code', 64);
            $table->string('payment_modality', 20);
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'cucon_code']);
            $table->index(['tenant_id', 'is_active', 'valid_from', 'valid_until'], 'payer_contracts_tenant_validity_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payer_contracts');
    }
};
