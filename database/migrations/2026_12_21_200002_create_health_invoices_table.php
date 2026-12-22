<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_invoices', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('payer_contract_id')->nullable()->constrained('payer_contracts')->nullOnDelete();
            $table->foreignId('encounter_id')->nullable()->constrained('clinical_encounters')->nullOnDelete();
            $table->string('invoice_number', 40);
            $table->string('cufe', 128)->nullable();
            $table->string('dian_status', 24)->default('draft');
            $table->decimal('subtotal_amount', 14, 2)->default(0);
            $table->decimal('copay_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('xml_storage_path', 255)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->date('due_radication_date')->nullable();
            $table->string('fluvia_document_id', 128)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'invoice_number'], 'health_inv_tenant_num_uk');
            $table->index(['tenant_id', 'dian_status', 'due_radication_date'], 'health_inv_tenant_dian_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_invoices');
    }
};
