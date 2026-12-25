<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\LandlordAuditAction;
use App\Models\SupportTicketAttachment;
use App\Services\Support\SupportAttachmentService;

readonly class PurgeExpiredSupportAttachmentsAction
{
    public function __construct(
        private SupportAttachmentService $attachmentService,
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    public function handle(string $source = 'scheduler'): int
    {
        $expired = SupportTicketAttachment::query()
            ->whereNull('purged_at')
            ->whereNotNull('purge_after_at')
            ->where('purge_after_at', '<=', now()->utc())
            ->get();

        $purgedCount = 0;

        foreach ($expired as $attachment) {
            if ($this->attachmentService->purgeAttachment($attachment)) {
                $purgedCount++;

                $this->landlordAuditLog->handle(
                    action: LandlordAuditAction::SupportAttachmentPurge,
                    auditable: $attachment,
                    actor: null,
                    targetTenantId: $attachment->ticket()->withoutGlobalScopes()->value('tenant_id'),
                    metadata: [
                        'attachment_id' => $attachment->id,
                        'mime_type' => $attachment->mime_type,
                    ],
                    source: $source,
                );
            }
        }

        return $purgedCount;
    }
}
