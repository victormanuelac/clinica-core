<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_incidents', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24)->default('incident');
            $table->string('severity', 24)->default('degraded');
            $table->string('status', 24)->default('investigating');
            $table->string('title', 180);
            $table->text('public_message');
            $table->json('affected_modules')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at'], 'platform_incidents_status_starts_idx');
        });

        Schema::create('platform_incident_tenants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_incident_id')->constrained('platform_incidents')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at');
            $table->timestamps();

            $table->unique(['platform_incident_id', 'tenant_id'], 'platform_incident_tenant_unique');
        });

        Schema::create('support_sensitive_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_type', 48);
            $table->string('summary', 240);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['support_ticket_id', 'verified_at'], 'support_sensitive_ticket_verified_idx');
        });

        Schema::create('support_nps_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('quarter', 10);
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'quarter'], 'support_nps_tenant_user_quarter_unique');
            $table->index(['quarter', 'score'], 'support_nps_quarter_score_idx');
        });

        Schema::create('help_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 180);
            $table->string('summary', 280)->nullable();
            $table->text('content_markdown');
            $table->string('kind', 24)->default('guide');
            $table->string('video_url', 255)->nullable();
            $table->unsignedTinyInteger('estimated_minutes')->default(2);
            $table->json('target_routes')->nullable();
            $table->json('target_roles')->nullable();
            $table->string('required_feature', 64)->nullable();
            $table->foreignId('source_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->boolean('no_phi_verified')->default(false);
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort_order')->default(100);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'kind', 'sort_order'], 'help_articles_published_kind_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('support_nps_responses');
        Schema::dropIfExists('support_sensitive_verifications');
        Schema::dropIfExists('platform_incident_tenants');
        Schema::dropIfExists('platform_incidents');
    }
};
