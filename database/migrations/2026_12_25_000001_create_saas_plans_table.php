<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->decimal('price_monthly_cop', 14, 2)->default(0);
            $table->decimal('price_quarterly_cop', 14, 2)->nullable();
            $table->decimal('price_yearly_cop', 14, 2)->nullable();
            $table->string('currency', 8)->default('COP');
            $table->string('fluvia_item_code_monthly', 64)->nullable();
            $table->string('fluvia_item_code_yearly', 64)->nullable();
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedSmallInteger('grace_days')->default(7);
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_professionals')->nullable();
            $table->unsignedInteger('max_consulting_rooms')->nullable();
            $table->unsignedInteger('max_monthly_encounters')->nullable();
            $table->json('feature_flags')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_plans');
    }
};
