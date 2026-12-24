<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketSource;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SupportTicketUpdatedNotification;
use App\Services\Support\SupportAttachmentService;
use App\Services\Support\SupportSlaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

readonly class CreateSupportTicketAction
{
    public function __construct(
        private SupportSlaService $slaService,
        private SupportAttachmentService $attachmentService,
    ) {}

    /**
     * @param  array{
     *     category: SupportTicketCategory|string,
     *     priority?: SupportTicketPriority|string,
     *     source?: SupportTicketSource|string,
     *     subject: string,
     *     body: string,
     *     context_route?: string|null,
     *     context_role?: string|null,
     *     context_request_id?: string|null,
     *     context_browser?: string|null,
     * }  $data
     */
    public function handle(
        Tenant $tenant,
        User $requester,
        array $data,
        ?UploadedFile $attachment = null,
        bool $noPhiConfirmed = false,
    ): SupportTicket {
        $category = $data['category'] instanceof SupportTicketCategory
            ? $data['category']
            : SupportTicketCategory::from($data['category']);

        $rawPriority = $data['priority'] ?? SupportTicketPriority::Medium;
        $priority = $rawPriority instanceof SupportTicketPriority
            ? $rawPriority
            : SupportTicketPriority::from($rawPriority);

        $rawSource = $data['source'] ?? SupportTicketSource::InApp;
        $source = $rawSource instanceof SupportTicketSource
            ? $rawSource
            : SupportTicketSource::from($rawSource);

        $dueAt = $this->slaService->calculateFirstResponseDueAt($tenant, $priority);

        $ticket = DB::transaction(function () use (
            $tenant,
            $requester,
            $category,
            $priority,
            $source,
            $data,
            $dueAt,
            $attachment,
            $noPhiConfirmed,
        ): SupportTicket {
            $ticketNumber = $this->nextTicketNumber();

            $ticket = SupportTicket::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'requester_user_id' => $requester->id,
                'ticket_number' => $ticketNumber,
                'category' => $category,
                'priority' => $priority,
                'status' => SupportTicketStatus::Open,
                'source' => $source,
                'subject' => Str::limit(trim($data['subject']), 180, ''),
                'context_route' => isset($data['context_route']) ? Str::limit(trim((string) $data['context_route']), 120, '') : null,
                'context_role' => isset($data['context_role']) ? Str::limit(trim((string) $data['context_role']), 64, '') : null,
                'context_request_id' => isset($data['context_request_id']) ? Str::limit(trim((string) $data['context_request_id']), 64, '') : null,
                'context_browser' => isset($data['context_browser']) ? Str::limit(trim((string) $data['context_browser']), 160, '') : null,
                'first_response_due_at' => $dueAt,
            ]);

            $message = SupportTicketMessage::query()->create([
                'support_ticket_id' => $ticket->id,
                'author_user_id' => $requester->id,
                'is_from_landlord' => false,
                'is_internal_note' => false,
                'body' => trim($data['body']),
            ]);

            if ($attachment instanceof UploadedFile) {
                $this->attachmentService->store(
                    ticket: $ticket,
                    message: $message,
                    uploader: $requester,
                    file: $attachment,
                    noPhiConfirmed: $noPhiConfirmed,
                );
            }

            return $ticket;
        });

        $requester->notify(SupportTicketUpdatedNotification::forTicket($ticket, 'Ticket creado'));

        return $ticket;
    }

    private function nextTicketNumber(): string
    {
        $year = now()->utc()->format('Y');
        $prefix = sprintf('SUP-%s-', $year);

        $latest = SupportTicket::withoutGlobalScopes()
            ->where('ticket_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $sequence = 1;

        if ($latest instanceof SupportTicket) {
            $suffix = (int) Str::afterLast($latest->ticket_number, '-');
            $sequence = max(1, $suffix + 1);
        }

        return sprintf('%s%05d', $prefix, $sequence);
    }
}
