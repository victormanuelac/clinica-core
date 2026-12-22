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
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('document_type', 10);
            $table->string('document_number_hash', 64);
            $table->text('document_number_encrypted');
            $table->text('first_name_encrypted');
            $table->text('last_name_encrypted');
            $table->text('full_name_encrypted');
            $table->date('birth_date');
            $table->string('biological_sex', 1);
            $table->text('phone_encrypted')->nullable();
            $table->text('email_encrypted')->nullable();
            $table->text('address_encrypted')->nullable();
            $table->string('municipality_code', 10)->nullable();
            $table->string('zone_code', 2)->default('01');
            $table->string('eps_code', 20)->nullable();
            $table->string('affiliation_regime', 20)->nullable();
            $table->string('vida_code', 64)->nullable();
            $table->text('allergies_encrypted')->nullable();
            $table->timestamp('habeas_data_accepted_at')->nullable();
            $table->string('habeas_data_version', 20)->nullable();
            $table->string('fluvia_third_party_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'document_type', 'document_number_hash'], 'patients_tenant_doc_unique');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
