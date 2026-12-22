<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_sync_logs', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('idempotency_key', 64);
            $table->string('event_id', 64)->nullable();
            $table->string('direction', 16)->default('outbound');
            $table->string('entity_type', 64);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('endpoint', 160);
            $table->string('status', 24)->default('queued');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('fluvia_external_id', 128)->nullable();
            $table->string('error_code', 64)->nullable();
            $table->json('payload_summary')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key'], 'erp_sync_tenant_idem_uk');
            $table->unique(['tenant_id', 'event_id'], 'erp_sync_tenant_event_uk');
            $table->index(['tenant_id', 'status', 'created_at'], 'erp_sync_tenant_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_sync_logs');
    }
};
