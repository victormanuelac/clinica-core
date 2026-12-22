<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_document_tokens', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('token', 64)->unique();
            $table->foreignId('encounter_id')->constrained('clinical_encounters')->cascadeOnDelete();
            $table->string('document_type', 32);
            $table->string('document_number', 40);
            $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('clinic_reps_code', 32)->nullable();
            $table->string('professional_rethus', 64);
            $table->string('document_hash_sha256', 64);
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'encounter_id', 'document_type'], 'doc_tokens_tenant_enc_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_document_tokens');
    }
};
