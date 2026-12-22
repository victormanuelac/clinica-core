<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rips_transmissions', function (Blueprint $table): void {
            $table->foreignId('base_transmission_id')
                ->nullable()
                ->after('encounter_id')
                ->constrained('rips_transmissions')
                ->nullOnDelete();
            $table->string('cuv_ack_storage_path', 255)
                ->nullable()
                ->after('cuv_code');
            $table->string('last_error_summary', 500)
                ->nullable()
                ->after('attempt_count');
        });
    }

    public function down(): void
    {
        Schema::table('rips_transmissions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('base_transmission_id');
            $table->dropColumn(['cuv_ack_storage_path', 'last_error_summary']);
        });
    }
};
