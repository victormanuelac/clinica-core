<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\LandlordAuditAction;
use App\Enums\SupportSuggestionStatus;
use App\Models\SupportSuggestion;
use App\Models\User;
use Illuminate\Support\Str;

readonly class ModerateSupportSuggestionAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    public function handle(
        SupportSuggestion $suggestion,
        User $actor,
        SupportSuggestionStatus $status,
        ?string $landlordNote = null,
    ): SupportSuggestion {
        $note = $landlordNote !== null ? trim($landlordNote) : null;

        $suggestion->forceFill([
            'status' => $status,
            'landlord_note' => $note !== null && $note !== '' ? Str::limit($note, 400, '') : null,
        ])->save();

        $this->landlordAuditLog->handle(
            action: LandlordAuditAction::SuggestionModerate,
            auditable: $suggestion,
            actor: $actor,
            targetTenantId: $suggestion->tenant_id,
            metadata: [
                'suggestion_id' => $suggestion->id,
                'status' => $status->value,
            ],
        );

        return $suggestion->refresh();
    }
}
