<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('nit', 32)->index();
            $table->string('reps_code', 32)->nullable();
            $table->string('subdomain', 63)->unique();
            $table->string('timezone', 64)->default('America/Bogota');
            $table->string('fluvia_tenant_host')->nullable();
            $table->text('fluvia_api_token_encrypted')->nullable();
            $table->text('fluvia_webhook_secret_encrypted')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['subdomain', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
