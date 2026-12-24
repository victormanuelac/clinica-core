<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\LandlordAuditAction;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\User;
use App\Notifications\SupportTicketUpdatedNotification;
use App\Services\Support\SupportChannelAlertDispatcher;
use Illuminate\Support\Facades\DB;

readonly class UpdateSupportTicketStatusAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $landlordAuditLog,
        private SupportChannelAlertDispatcher $channelDispatcher,
    ) {}

    public function handle(
        SupportTicket $ticket,
        User $actor,
        ?SupportTicketStatus $status = null,
        ?SupportTicketPriority $priority = null,
        ?int $assignedLandlordUserId = null,
        bool $updateAssignee = false,
    ): SupportTicket {
        $previousStatus = $ticket->status;

        DB::transaction(function () use (
            $ticket,
            $actor,
            $status,
            $priority,
            $assignedLandlordUserId,
            $updateAssignee,
        ): void {
            $updates = [];

            if ($status instanceof SupportTicketStatus) {
                $updates['status'] = $status;

                if ($status === SupportTicketStatus::Resolved && $ticket->resolved_at === null) {
                    $updates['resolved_at'] = now()->utc();
                }

                if ($status === SupportTicketStatus::Closed) {
                    $updates['closed_at'] = now()->utc();

                    if ($ticket->resolved_at === null) {
                        $updates['resolved_at'] = now()->utc();
                    }

                    // Purga automática de adjuntos a los 45 días del cierre (Ley 1581)
                    SupportTicketAttachment::query()
                        ->where('support_ticket_id', $ticket->id)
                        ->whereNull('purged_at')
                        ->update(['purge_after_at' => now()->utc()->addDays(45)]);
                }
            }

            if ($priority instanceof SupportTicketPriority) {
                $updates['priority'] = $priority;
            }

            if ($updateAssignee) {
                $updates['assigned_landlord_user_id'] = $assignedLandlordUserId;
            }

            if ($updates !== []) {
                $ticket->forceFill($updates)->save();
            }

            $this->landlordAuditLog->handle(
                action: LandlordAuditAction::SupportTicketUpdate,
                auditable: $ticket,
                actor: $actor,
                targetTenantId: $ticket->tenant_id,
                metadata: [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $ticket->status->value,
                    'priority' => $ticket->priority->value,
                    'assigned_landlord_user_id' => $ticket->assigned_landlord_user_id,
                ],
            );
        });

        if ($status instanceof SupportTicketStatus && $status !== $previousStatus) {
            $requester = $ticket->requester()->first();

            if ($requester instanceof User) {
                $requester->notify(SupportTicketUpdatedNotification::forTicket(
                    $ticket,
                    sprintf('Estado actualizado a %s', $status->label()),
                ));
            }

            $this->channelDispatcher->notifyTicketEvent(
                $ticket,
                'status',
                sprintf('Estado actualizado a %s', $status->label()),
            );
        }

        return $ticket->refresh();
    }
}
