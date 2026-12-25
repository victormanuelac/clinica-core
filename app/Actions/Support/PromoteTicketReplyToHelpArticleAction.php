<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\HelpArticleKind;
use App\Enums\LandlordAuditAction;
use App\Models\HelpArticle;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\Support\PhiRedactionService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class PromoteTicketReplyToHelpArticleAction
{
    public function __construct(
        private PhiRedactionService $redactionService,
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    /**
     * Promueve una respuesta pública de soporte a un borrador de guía (is_published = false,
     * no_phi_verified = false) para revisión humana obligatoria antes de publicar.
     */
    public function handle(SupportTicket $ticket, SupportTicketMessage $message, User $actor): HelpArticle
    {
        if ($message->support_ticket_id !== $ticket->id || $message->is_internal_note) {
            throw ValidationException::withMessages([
                'message' => 'Solo se pueden promover respuestas públicas pertenecientes al ticket.',
            ]);
        }

        $baseSlug = Str::slug(Str::limit($ticket->subject, 80, '')) ?: 'guia-soporte';
        $slug = sprintf('%s-%s', $baseSlug, Str::lower(Str::random(5)));
        $redactedBody = (string) $this->redactionService->redact($message->body);

        $article = HelpArticle::query()->create([
            'slug' => Str::limit($slug, 120, ''),
            'title' => Str::limit($ticket->subject, 180, ''),
            'summary' => sprintf('Borrador generado desde %s (%s). Revisar y confirmar Cero PHI antes de publicar.', $ticket->ticket_number, $ticket->category->label()),
            'content_markdown' => $redactedBody,
            'kind' => HelpArticleKind::Guide,
            'estimated_minutes' => 2,
            'target_routes' => $ticket->context_route ? [$ticket->context_route] : null,
            'target_roles' => $ticket->context_role ? [$ticket->context_role] : null,
            'source_ticket_id' => $ticket->id,
            'no_phi_verified' => false,
            'is_published' => false,
            'sort_order' => 100,
            'created_by_user_id' => $actor->id,
        ]);

        $this->landlordAuditLog->handle(
            action: LandlordAuditAction::HelpArticlePromote,
            auditable: $article,
            actor: $actor,
            targetTenantId: $ticket->tenant_id,
            metadata: [
                'ticket_number' => $ticket->ticket_number,
                'article_slug' => $article->slug,
            ],
        );

        return $article;
    }
}
