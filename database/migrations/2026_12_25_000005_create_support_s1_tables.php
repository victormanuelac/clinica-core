<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requester_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_landlord_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ticket_number', 32)->unique();
            $table->string('category', 32);
            $table->string('priority', 24)->default('medium');
            $table->string('status', 24)->default('open');
            $table->string('source', 32)->default('in_app');
            $table->string('subject', 180);
            $table->string('context_route', 120)->nullable();
            $table->string('context_role', 64)->nullable();
            $table->string('context_request_id', 64)->nullable()->index();
            $table->string('context_browser', 160)->nullable();
            $table->timestamp('first_response_due_at');
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedTinyInteger('csat_score')->nullable();
            $table->string('csat_comment', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'first_response_due_at'], 'support_tickets_tenant_status_sla_idx');
            $table->index(['tenant_id', 'requester_user_id'], 'support_tickets_tenant_requester_idx');
            $table->index(['status', 'first_response_due_at'], 'support_tickets_status_sla_idx');
        });

        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_from_landlord')->default(false);
            $table->boolean('is_internal_note')->default(false);
            $table->text('body');
            $table->timestamps();

            $table->index(['support_ticket_id', 'is_internal_note', 'created_at'], 'support_messages_ticket_internal_idx');
        });

        Schema::create('support_ticket_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('support_ticket_message_id')->nullable()->constrained('support_ticket_messages')->cascadeOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 255);
            $table->string('original_name', 180);
            $table->string('mime_type', 80);
            $table->unsignedInteger('size_bytes');
            $table->boolean('no_phi_confirmed')->default(false);
            $table->timestamp('purge_after_at')->nullable()->index();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_attachments');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
