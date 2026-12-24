<?php

declare(strict_types=1);

use App\Actions\Support\GenerateProactiveSupportTicketsAction;
use App\Actions\Support\PromoteTicketReplyToHelpArticleAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\RequestSensitiveSupportVerificationAction;
use App\Actions\Support\SubmitSupportNpsAction;
use App\Actions\Support\UpdateSupportTicketStatusAction;
use App\Enums\SensitiveSupportActionType;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Models\SupportNpsResponse;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\SupportAttachmentService;
use App\Services\Support\SupportDuplicateDetectionService;
use App\Services\Support\SupportTechnicalDiagnosticsService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Layout('layouts::landlord')] #[Title('Soporte técnico · Landlord')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $priorityFilter = '';

    public string $categoryFilter = '';

    public ?int $selectedTicketId = null;

    public string $replyBody = '';

    public bool $isInternalNote = false;

    public string $newStatus = 'in_progress';

    public string $newPriority = 'medium';

    public ?int $assignedLandlordUserId = null;

    public string $sensitiveActionType = 'change_admin_ips';

    public string $sensitiveSummary = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPriorityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function selectTicket(int $ticketId): void
    {
        $ticket = SupportTicket::withoutGlobalScopes()->findOrFail($ticketId);
        $this->authorize('manageLandlord', $ticket);

        $this->selectedTicketId = $ticket->id;
        $this->newStatus = $ticket->status->value;
        $this->newPriority = $ticket->priority->value;
        $this->assignedLandlordUserId = $ticket->assigned_landlord_user_id;
        $this->replyBody = '';
        $this->isInternalNote = false;
    }

    public function applyMacro(string $macroKey): void
    {
        $macros = $this->macros();

        if (isset($macros[$macroKey])) {
            $this->replyBody = $macros[$macroKey]['body'];
            $this->isInternalNote = false;
        }
    }

    public function sendReply(ReplySupportTicketAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('manageLandlord', $ticket);

        $this->validate([
            'replyBody' => ['required', 'string', 'min:3', 'max:5000'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();

        $action->handle(
            ticket: $ticket,
            author: $actor,
            body: $this->replyBody,
            isFromLandlord: true,
            isInternalNote: $this->isInternalNote,
        );

        $wasInternal = $this->isInternalNote;
        $this->replyBody = '';
        $this->isInternalNote = false;
        unset($this->selectedTicket, $this->kpis);

        Flux::toast(
            heading: $wasInternal ? 'Nota interna guardada' : 'Respuesta enviada a la clínica',
            text: $wasInternal ? 'Visible únicamente para operadores Landlord.' : 'Se envió aviso por correo sin contenido clínico.',
            variant: 'success',
        );
    }

    public function updateTicketMeta(UpdateSupportTicketStatusAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('manageLandlord', $ticket);

        /** @var User $actor */
        $actor = auth()->user();

        $action->handle(
            ticket: $ticket,
            actor: $actor,
            status: SupportTicketStatus::from($this->newStatus),
            priority: SupportTicketPriority::from($this->newPriority),
            assignedLandlordUserId: $this->assignedLandlordUserId,
            updateAssignee: true,
        );

        unset($this->selectedTicket, $this->kpis);
        Flux::toast(heading: 'Ticket actualizado', text: 'Se guardaron estado, prioridad y responsable.', variant: 'success');
    }

    public function runProactiveCheck(GenerateProactiveSupportTicketsAction $action): void
    {
        $this->authorize('create', Tenant::class);
        $result = $action->handle(source: 'user');
        unset($this->tickets, $this->kpis, $this->duplicateClusters);

        Flux::toast(
            heading: 'Monitoreo proactivo ejecutado',
            text: sprintf('Tickets proactivos creados: %d (omitidos: %d).', $result['created'], $result['skipped_duplicates']),
            variant: 'success',
        );
    }

    public function requestSensitiveVerification(RequestSensitiveSupportVerificationAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('manageLandlord', $ticket);

        $this->validate([
            'sensitiveActionType' => ['required', 'string'],
            'sensitiveSummary' => ['required', 'string', 'min:5', 'max:240'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();

        $action->handle(
            ticket: $ticket,
            actor: $actor,
            actionType: SensitiveSupportActionType::from($this->sensitiveActionType),
            summary: $this->sensitiveSummary,
        );

        $this->sensitiveSummary = '';
        unset($this->selectedTicket);

        Flux::toast(heading: 'Verificación enviada', text: 'Se envió enlace de confirmación al correo del Administrador IPS.', variant: 'success');
    }

    public function promoteReplyToGuide(int $messageId, PromoteTicketReplyToHelpArticleAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('manageLandlord', $ticket);
        $message = SupportTicketMessage::query()->findOrFail($messageId);
        /** @var User $actor */
        $actor = auth()->user();

        $article = $action->handle($ticket, $message, $actor);

        Flux::toast(
            heading: 'Borrador de guía creado',
            text: sprintf('Revísalo y confirma Cero PHI en /landlord/ayuda (%s).', $article->slug),
            variant: 'success',
        );
    }

    /**
     * @return array<int, array{category: string, category_label: string, ticket_count: int, tenant_count: int}>
     */
    #[Computed]
    public function duplicateClusters(): array
    {
        return app(SupportDuplicateDetectionService::class)->detectClusters();
    }

    public function attachmentDownloadUrl(SupportTicketAttachment $attachment): string
    {
        return app(SupportAttachmentService::class)->signedLandlordDownloadUrl($attachment);
    }

    /**
     * @return array{open_count: int, sla_breached: int, avg_first_response_minutes: int|null, csat_avg: float|null, csat_count: int, nps_score: int|null, nps_count: int}
     */
    #[Computed]
    public function kpis(): array
    {
        $openTickets = SupportTicket::withoutGlobalScopes()
            ->whereNotIn('status', [SupportTicketStatus::Resolved->value, SupportTicketStatus::Closed->value])
            ->get();

        $slaBreached = $openTickets->filter(static fn (SupportTicket $ticket): bool => $ticket->isSlaBreached())->count();

        $responded = SupportTicket::withoutGlobalScopes()
            ->whereNotNull('first_responded_at')
            ->where('created_at', '>=', now()->utc()->subDays(30))
            ->get(['created_at', 'first_responded_at']);

        $avgMinutes = null;

        if ($responded->isNotEmpty()) {
            $totalMinutes = 0;

            foreach ($responded as $item) {
                if ($item->created_at !== null && $item->first_responded_at !== null) {
                    $totalMinutes += max(0, (int) $item->created_at->diffInMinutes($item->first_responded_at));
                }
            }

            $avgMinutes = (int) round($totalMinutes / $responded->count());
        }

        $csatScores = SupportTicket::withoutGlobalScopes()
            ->whereNotNull('csat_score')
            ->where('updated_at', '>=', now()->utc()->subDays(30))
            ->pluck('csat_score');

        $npsScores = SupportNpsResponse::withoutGlobalScopes()
            ->where('quarter', SubmitSupportNpsAction::currentQuarter())
            ->pluck('score');

        $npsScore = null;

        if ($npsScores->isNotEmpty()) {
            $promoters = $npsScores->filter(static fn (mixed $s): bool => (int) $s >= 9)->count();
            $detractors = $npsScores->filter(static fn (mixed $s): bool => (int) $s <= 6)->count();
            $npsScore = (int) round((($promoters - $detractors) / $npsScores->count()) * 100);
        }

        return [
            'open_count' => $openTickets->count(),
            'sla_breached' => $slaBreached,
            'avg_first_response_minutes' => $avgMinutes,
            'csat_avg' => $csatScores->isNotEmpty() ? round((float) $csatScores->avg(), 1) : null,
            'csat_count' => $csatScores->count(),
            'nps_score' => $npsScore,
            'nps_count' => $npsScores->count(),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, SupportTicket>
     */
    #[Computed]
    public function tickets(): LengthAwarePaginator
    {
        $query = SupportTicket::withoutGlobalScopes()
            ->with(['tenant:id,name,subdomain', 'requester:id,name', 'assignee:id,name']);

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('ticket_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('context_request_id', 'like', $term)
                    ->orWhereHas('tenant', static fn ($tenantQuery) => $tenantQuery->where('name', 'like', $term)->orWhere('subdomain', 'like', $term));
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->priorityFilter !== '') {
            $query->where('priority', $this->priorityFilter);
        }

        if ($this->categoryFilter !== '') {
            $query->where('category', $this->categoryFilter);
        }

        // Priorizar cola por SLA más próximo a vencer
        return $query
            ->orderByRaw("CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END ASC")
            ->orderBy('first_response_due_at')
            ->paginate(12);
    }

    #[Computed]
    public function selectedTicket(): ?SupportTicket
    {
        if ($this->selectedTicketId === null) {
            return null;
        }

        return SupportTicket::withoutGlobalScopes()
            ->with([
                'tenant:id,name,subdomain,status',
                'requester:id,name,email',
                'assignee:id,name',
                'messages.author:id,name',
                'messages.attachments',
                'sensitiveVerifications.verifier:id,name',
            ])
            ->find($this->selectedTicketId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function diagnostics(): ?array
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return null;
        }

        return app(SupportTechnicalDiagnosticsService::class)->forTicket($ticket);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function landlordOperators(): Collection
    {
        return User::query()
            ->whereNotNull('landlord_role')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return array<string, array{label: string, body: string}>
     */
    #[Computed]
    public function macros(): array
    {
        return [
            'rips_muv' => [
                'label' => 'Revisión rechazo MUV',
                'body' => 'Revisamos la telemetría técnica de tus transmisiones RIPS/MUV (sin acceder a historias clínicas). Por favor verifica el código de error reportado en el tablero FEV-RIPS y utiliza la opción de corregir y reenviar con Nota RS si ya existe factura emitida.',
            ],
            'fluvia_sync' => [
                'label' => 'Sincronización Fluvia ERP',
                'body' => 'Verificamos los registros técnicos de sincronización hacia Fluvia ERP. Por favor confirma que el token de la sede siga vigente y que exista un turno de caja abierto en Fluvia antes de reintentar desde el tablero de integraciones.',
            ],
            'resolved_confirm' => [
                'label' => 'Confirmar resolución',
                'body' => 'Aplicamos los ajustes técnicos correspondientes. Por favor valida en tu pantalla si la operación responde con normalidad y confírmanos para marcar la solicitud como resuelta.',
            ],
        ];
    }
};
