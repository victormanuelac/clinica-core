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
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('status', 24)->default('active')->after('timezone')->index();
            $table->boolean('suspended_by_billing')->default(false)->after('is_active');
            $table->string('contact_name', 160)->nullable()->after('suspended_by_billing');
            $table->string('contact_email', 190)->nullable()->after('contact_name');
            $table->string('billing_email', 190)->nullable()->after('contact_email');
            $table->string('contact_phone', 40)->nullable()->after('billing_email');
            $table->string('city', 120)->nullable()->after('contact_phone');
            $table->timestamp('suspended_at')->nullable()->after('city');
            $table->string('suspension_reason', 255)->nullable()->after('suspended_at');
            $table->timestamp('archived_at')->nullable()->after('suspension_reason');
            $table->text('internal_notes')->nullable()->after('archived_at');
        });

        DB::table('tenants')
            ->where('is_active', false)
            ->update(['status' => 'archived']);

        Schema::table('users', function (Blueprint $table): void {
            $table->string('landlord_role', 32)->nullable()->after('email')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['landlord_role']);
            $table->dropColumn('landlord_role');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status',
                'suspended_by_billing',
                'contact_name',
                'contact_email',
                'billing_email',
                'contact_phone',
                'city',
                'suspended_at',
                'suspension_reason',
                'archived_at',
                'internal_notes',
            ]);
        });
    }
};
