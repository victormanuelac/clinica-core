<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\LandlordAuditAction;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Notifications\SupportTicketUpdatedNotification;
use App\Services\Support\SupportAttachmentService;
use App\Services\Support\SupportChannelAlertDispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class ReplySupportTicketAction
{
    public function __construct(
        private SupportAttachmentService $attachmentService,
        private RecordLandlordAuditLogAction $landlordAuditLog,
        private SupportChannelAlertDispatcher $channelDispatcher,
    ) {}

    public function handle(
        SupportTicket $ticket,
        User $author,
        string $body,
        bool $isFromLandlord = false,
        bool $isInternalNote = false,
        ?UploadedFile $attachment = null,
        bool $noPhiConfirmed = false,
    ): SupportTicketMessage {
        if ($isInternalNote && ! $isFromLandlord) {
            throw ValidationException::withMessages([
                'isInternalNote' => 'Solo operadores Landlord pueden registrar notas internas.',
            ]);
        }

        $trimmedBody = trim($body);

        if ($trimmedBody === '') {
            throw ValidationException::withMessages([
                'replyBody' => 'Escribe un mensaje antes de enviar.',
            ]);
        }

        $message = DB::transaction(function () use (
            $ticket,
            $author,
            $trimmedBody,
            $isFromLandlord,
            $isInternalNote,
            $attachment,
            $noPhiConfirmed,
        ): SupportTicketMessage {
            $message = SupportTicketMessage::query()->create([
                'support_ticket_id' => $ticket->id,
                'author_user_id' => $author->id,
                'is_from_landlord' => $isFromLandlord,
                'is_internal_note' => $isInternalNote,
                'body' => $trimmedBody,
            ]);

            if ($attachment instanceof UploadedFile) {
                $this->attachmentService->store(
                    ticket: $ticket,
                    message: $message,
                    uploader: $author,
                    file: $attachment,
                    noPhiConfirmed: $noPhiConfirmed,
                );
            }

            if ($isFromLandlord && ! $isInternalNote) {
                $updates = [
                    'status' => SupportTicketStatus::WaitingClient,
                ];

                if ($ticket->first_responded_at === null) {
                    $updates['first_responded_at'] = now()->utc();
                }

                if ($ticket->assigned_landlord_user_id === null) {
                    $updates['assigned_landlord_user_id'] = $author->id;
                }

                $ticket->forceFill($updates)->save();
            } elseif (! $isFromLandlord && in_array($ticket->status, [SupportTicketStatus::WaitingClient, SupportTicketStatus::Resolved], true)) {
                $ticket->forceFill([
                    'status' => SupportTicketStatus::Open,
                    'resolved_at' => null,
                ])->save();
            }

            if ($isFromLandlord) {
                $this->landlordAuditLog->handle(
                    action: LandlordAuditAction::SupportTicketReply,
                    auditable: $ticket,
                    actor: $author,
                    targetTenantId: $ticket->tenant_id,
                    metadata: [
                        'ticket_number' => $ticket->ticket_number,
                        'is_internal_note' => $isInternalNote,
                    ],
                );
            }

            return $message;
        });

        if ($isFromLandlord && ! $isInternalNote) {
            $requester = $ticket->requester()->first();

            if ($requester instanceof User) {
                $requester->notify(SupportTicketUpdatedNotification::forTicket($ticket, 'Nueva respuesta de soporte'));
            }

            $this->channelDispatcher->notifyTicketEvent($ticket, 'reply', 'Nueva respuesta de soporte');
        }

        return $message;
    }
}
