<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_schedule_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('slot_interval_minutes')->default(15);
            $table->unsignedTinyInteger('grid_start_hour')->default(7);
            $table->unsignedTinyInteger('grid_end_hour')->default(20);
            $table->json('business_hours');
            $table->string('default_consulting_room', 64)->nullable();
            $table->boolean('allow_double_booking')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_schedule_settings');
    }
};
