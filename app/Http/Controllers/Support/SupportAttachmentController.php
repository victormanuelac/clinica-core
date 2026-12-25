<?php

declare(strict_types=1);

namespace App\Http\Controllers\Support;

use App\Actions\Audit\RecordAuditLogAction;
use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\LandlordAuditAction;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportAttachmentController extends Controller
{
    public function downloadTenant(
        Request $request,
        int $attachment,
        RecordAuditLogAction $auditLog,
    ): StreamedResponse {
        if (! $request->hasValidSignature()) {
            abort(403, 'Enlace de descarga expirado o inválido.');
        }

        $record = SupportTicketAttachment::query()->findOrFail($attachment);
        $ticket = SupportTicket::query()->findOrFail($record->support_ticket_id);

        Gate::authorize('view', $ticket);

        if ($record->isPurged() || ! Storage::disk($record->disk)->exists($record->storage_path)) {
            abort(404, 'El adjunto ya fue purgado o no está disponible.');
        }

        /** @var User $user */
        $user = $request->user();

        $auditLog->handle(
            action: AuditAction::Export,
            auditable: $ticket,
            actor: $user,
            metadata: [
                'ticket_number' => $ticket->ticket_number,
                'attachment_id' => $record->id,
                'mime_type' => $record->mime_type,
            ],
        );

        return Storage::disk($record->disk)->download(
            $record->storage_path,
            $record->original_name,
            ['Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0'],
        );
    }

    public function downloadLandlord(
        Request $request,
        int $attachment,
        RecordLandlordAuditLogAction $landlordAuditLog,
    ): StreamedResponse {
        if (! $request->hasValidSignature()) {
            abort(403, 'Enlace de descarga expirado o inválido.');
        }

        $record = SupportTicketAttachment::query()->findOrFail($attachment);
        $ticket = SupportTicket::withoutGlobalScopes()->findOrFail($record->support_ticket_id);

        Gate::authorize('manageLandlord', $ticket);

        if ($record->isPurged() || ! Storage::disk($record->disk)->exists($record->storage_path)) {
            abort(404, 'El adjunto ya fue purgado o no está disponible.');
        }

        /** @var User $user */
        $user = $request->user();

        $landlordAuditLog->handle(
            action: LandlordAuditAction::SupportAttachmentDownload,
            auditable: $record,
            actor: $user,
            targetTenantId: $ticket->tenant_id,
            metadata: [
                'ticket_number' => $ticket->ticket_number,
                'attachment_id' => $record->id,
                'mime_type' => $record->mime_type,
            ],
        );

        return Storage::disk($record->disk)->download(
            $record->storage_path,
            $record->original_name,
            ['Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0'],
        );
    }
}
