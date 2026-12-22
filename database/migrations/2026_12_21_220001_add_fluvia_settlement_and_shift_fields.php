<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payer_contracts', function (Blueprint $table): void {
            $table->string('fluvia_third_party_id', 128)->nullable()->after('is_active');
        });

        Schema::table('specialist_visit_schedules', function (Blueprint $table): void {
            $table->decimal('settlement_amount', 14, 2)->nullable()->after('notes');
            $table->timestamp('settled_at')->nullable()->after('settlement_amount');
            $table->string('fluvia_payable_id', 128)->nullable()->after('settled_at');
        });

        Schema::table('erp_connections', function (Blueprint $table): void {
            $table->boolean('cash_shift_open')->default(true)->after('last_verified_at');
            $table->string('last_low_stock_alert', 255)->nullable()->after('cash_shift_open');
            $table->timestamp('last_cash_alert_at')->nullable()->after('last_low_stock_alert');
        });
    }

    public function down(): void
    {
        Schema::table('erp_connections', function (Blueprint $table): void {
            $table->dropColumn(['cash_shift_open', 'last_low_stock_alert', 'last_cash_alert_at']);
        });

        Schema::table('specialist_visit_schedules', function (Blueprint $table): void {
            $table->dropColumn(['settlement_amount', 'settled_at', 'fluvia_payable_id']);
        });

        Schema::table('payer_contracts', function (Blueprint $table): void {
            $table->dropColumn(['fluvia_third_party_id']);
        });
    }
};
