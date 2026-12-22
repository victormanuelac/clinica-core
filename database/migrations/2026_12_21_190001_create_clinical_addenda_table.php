<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_addenda', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('evolution_id')->constrained('clinical_evolutions')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 255);
            $table->text('addendum_text_encrypted');
            $table->string('integrity_hash_sha256', 64);
            $table->timestamps();

            $table->index(['tenant_id', 'encounter_id', 'created_at']);
            $table->index(['tenant_id', 'evolution_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_addenda');
    }
};
