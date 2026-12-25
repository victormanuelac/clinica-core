<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_support_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 24); // telegram | whatsapp
            $table->boolean('is_enabled')->default(false);
            $table->string('destination', 160)->nullable(); // chat_id o teléfono administrativo +57...
            $table->text('credentials_encrypted')->nullable(); // JSON cifrado (bot_token o access_token + phone_number_id)
            $table->boolean('notify_on_reply')->default(true);
            $table->boolean('notify_on_status_change')->default(true);
            $table->boolean('notify_on_incident')->default(true);
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamp('last_dispatched_at')->nullable();
            $table->string('last_error', 280)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'channel'], 'tenant_support_channels_unique');
        });

        Schema::create('support_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 32)->default('otro');
            $table->string('title', 180);
            $table->text('description');
            $table->string('status', 24)->default('pending_review');
            $table->string('landlord_note', 400)->nullable();
            $table->unsignedInteger('votes_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'votes_count'], 'support_suggestions_status_votes_idx');
        });

        Schema::create('support_suggestion_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_suggestion_id')->constrained('support_suggestions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['support_suggestion_id', 'user_id'], 'support_suggestion_votes_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_suggestion_votes');
        Schema::dropIfExists('support_suggestions');
        Schema::dropIfExists('tenant_support_channels');
    }
};
