<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_invoices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('tenant_subscription_id')->constrained('tenant_subscriptions')->restrictOnDelete();
            $table->foreignId('saas_plan_id')->constrained('saas_plans')->restrictOnDelete();
            $table->string('idempotency_key', 120)->unique();
            $table->string('fluvia_invoice_id', 120)->nullable()->unique();
            $table->string('invoice_number', 64)->nullable()->index();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('issued_at')->nullable();
            $table->date('due_date')->index();
            $table->decimal('subtotal_cop', 14, 2)->default(0);
            $table->decimal('tax_cop', 14, 2)->default(0);
            $table->decimal('total_cop', 14, 2)->default(0);
            $table->decimal('paid_cop', 14, 2)->default(0);
            $table->string('status', 24)->default('draft')->index();
            $table->timestamp('paid_at')->nullable();
            $table->string('fluvia_payment_reference', 120)->nullable();
            $table->string('fluvia_pdf_url', 512)->nullable();
            $table->string('sync_status', 24)->default('pending')->index();
            $table->text('sync_error')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('landlord_billing_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32)->default('fluvia_saas')->unique();
            $table->string('base_url', 255);
            $table->string('tenant_host', 190);
            $table->text('api_token_encrypted')->nullable();
            $table->text('webhook_secret_encrypted')->nullable();
            $table->unsignedSmallInteger('emit_days_before_cutoff')->default(5);
            $table->unsignedSmallInteger('default_payment_days')->default(5);
            $table->boolean('is_active')->default(false);
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('landlord_billing_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->unsignedBigInteger('saas_invoice_id')->nullable()->index();
            $table->string('idempotency_key', 140)->unique();
            $table->string('event_id', 140)->nullable()->unique();
            $table->string('direction', 16);
            $table->string('endpoint', 160);
            $table->string('status', 24)->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('payload_summary')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landlord_billing_sync_logs');
        Schema::dropIfExists('landlord_billing_connections');
        Schema::dropIfExists('saas_invoices');
    }
};
