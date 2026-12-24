<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('saas_plan_id')->constrained('saas_plans')->restrictOnDelete();
            $table->foreignId('pending_plan_id')->nullable()->constrained('saas_plans')->nullOnDelete();
            $table->string('billing_cycle', 24)->default('monthly');
            $table->string('pending_billing_cycle', 24)->nullable();
            $table->string('billing_mode', 24)->default('fluvia_auto');
            $table->string('status', 32)->default('trialing')->index();
            $table->decimal('price_agreed_cop', 14, 2)->default(0);
            $table->unsignedSmallInteger('grace_days_override')->nullable();
            $table->json('quota_overrides')->nullable();
            $table->json('feature_overrides')->nullable();
            $table->boolean('auto_suspend')->default(true);
            $table->string('fluvia_customer_id', 120)->nullable()->index();
            $table->timestamp('starts_at');
            $table->timestamp('trial_ends_at')->nullable()->index();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable()->index();
            $table->timestamp('next_billing_at')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable()->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('landlord_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->unsignedBigInteger('target_tenant_id')->nullable()->index();
            $table->string('source', 32)->default('user');
            $table->string('action', 64)->index();
            $table->string('auditable_type', 160);
            $table->string('auditable_id', 64);
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('occurred_at')->index();

            $table->index(['target_tenant_id', 'occurred_at']);
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared("
                CREATE TRIGGER trg_landlord_audit_logs_no_update BEFORE UPDATE ON landlord_audit_logs
                FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora del Landlord es estrictamente inmutable.'
            ");

            DB::unprepared("
                CREATE TRIGGER trg_landlord_audit_logs_no_delete BEFORE DELETE ON landlord_audit_logs
                FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar registros de la bitacora del Landlord.'
            ");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER trg_landlord_audit_logs_no_update BEFORE UPDATE ON landlord_audit_logs
                BEGIN
                    SELECT RAISE(ABORT, 'La bitacora del Landlord es estrictamente inmutable.');
                END
            ");

            DB::unprepared("
                CREATE TRIGGER trg_landlord_audit_logs_no_delete BEFORE DELETE ON landlord_audit_logs
                BEGIN
                    SELECT RAISE(ABORT, 'Prohibido eliminar registros de la bitacora del Landlord.');
                END
            ");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_landlord_audit_logs_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_landlord_audit_logs_no_delete');
        }

        Schema::dropIfExists('landlord_audit_logs');
        Schema::dropIfExists('tenant_subscriptions');
    }
};
