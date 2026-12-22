<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consulting_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 64);
            $table->string('floor_or_wing', 64)->nullable();
            $table->string('specialty_focus', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'consulting_rooms_tenant_code_unique');
            $table->unique(['tenant_id', 'name'], 'consulting_rooms_tenant_name_unique');
            $table->index(['tenant_id', 'is_active'], 'consulting_rooms_tenant_active_idx');
        });

        Schema::create('consulting_room_professional', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('consulting_room_id')->constrained('consulting_rooms')->cascadeOnDelete();
            $table->foreignId('professional_id')->constrained('professionals')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['consulting_room_id', 'professional_id'], 'room_professional_unique');
            $table->index(['tenant_id', 'professional_id', 'is_primary'], 'room_prof_tenant_primary_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consulting_room_professional');
        Schema::dropIfExists('consulting_rooms');
    }
};
