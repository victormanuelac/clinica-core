<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table): void {
            $table->string('authorization_number', 40)->nullable()->after('modality_code');
            $table->string('siras_registration_number', 40)->nullable()->after('authorization_number');
            $table->decimal('dispensing_amount', 14, 2)->default(0)->after('siras_registration_number');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table): void {
            $table->dropColumn(['authorization_number', 'siras_registration_number', 'dispensing_amount']);
        });
    }
};
