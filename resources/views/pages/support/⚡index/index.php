<?php

declare(strict_types=1);

use App\Actions\Support\CreateSupportTicketAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\SaveTenantSupportChannelAction;
use App\Actions\Support\SubmitSupportCsatAction;
use App\Actions\Support\SubmitSupportNpsAction;
use App\Actions\Support\SubmitSupportSuggestionAction;
use App\Actions\Support\TestTenantSupportChannelAction;
use App\Actions\Support\ToggleSupportSuggestionVoteAction;
use App\Enums\ClinicRole;
use App\Enums\SupportChannelType;
use App\Enums\SupportSuggestionStatus;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketSource;
use App\Models\HelpArticle;
use App\Models\SupportNpsResponse;
use App\Models\SupportSuggestion;
use App\Models\SupportSuggestionVote;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\Tenant;
use App\Models\TenantSupportChannel;
use App\Models\User;
use App\Policies\SupportTicketPolicy;
use App\Services\Support\ClinicOnboardingChecklistService;
use App\Services\Support\ContextualHelpService;
use App\Services\Support\SupportAttachmentService;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

return new #[Title('Ayuda y soporte')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $activeTab = 'tickets';

    public string $helpSearch = '';

    public ?int $npsScore = null;

    public string $npsComment = '';

    // S5: Canales Telegram / WhatsApp decididos por AdminIps
    public bool $telegramEnabled = false;

    public string $telegramChatId = '';

    public string $telegramBotToken = '';

    public bool $telegramNotifyReply = true;

    public bool $telegramNotifyStatus = true;

    public bool $telegramNotifyIncident = true;

    public bool $whatsappEnabled = false;

    public string $whatsappPhone = '';

    public string $whatsappPhoneNumberId = '';

    public string $whatsappAccessToken = '';

    public bool $whatsappNotifyReply = true;

    public bool $whatsappNotifyStatus = true;

    public bool $whatsappNotifyIncident = true;

    // S5: Sugerencias comunitarias anónimas
    public string $suggestionCategory = 'otro';

    public string $suggestionTitle = '';

    public string $suggestionDescription = '';

    public string $search = '';

    public string $statusFilter = '';

    public ?int $selectedTicketId = null;

    public bool $showCreateForm = false;

    // Formulario de nuevo ticket
    public string $category = 'rips_muv';

    public string $priority = 'medium';

    public string $subject = '';

    public string $body = '';

    public string $contextRoute = '';

    public string $contextRequestId = '';

    public string $source = 'in_app';

    public mixed $attachment = null;

    public bool $noPhiConfirmed = false;

    // Respuesta en hilo
    public string $replyBody = '';

    public mixed $replyAttachment = null;

    public bool $replyNoPhiConfirmed = false;

    // Encuesta CSAT
    public ?int $csatScore = null;

    public string $csatComment = '';

    public function mount(): void
    {
        $this->authorize('viewAny', SupportTicket::class);

        if (request()->boolean('report')) {
            $this->showCreateForm = true;
            $this->source = SupportTicketSource::ErrorReport->value;
            $this->contextRequestId = Str::limit(trim((string) request()->query('request_id', '')), 64, '');
            $this->contextRoute = Str::limit(trim((string) request()->query('from_route', '')), 120, '');
        }

        $ticketParam = trim((string) request()->query('ticket', ''));

        if ($ticketParam !== '') {
            $found = $this->scopedQuery()->where('ticket_number', $ticketParam)->first();

            if ($found instanceof SupportTicket) {
                $this->selectedTicketId = $found->id;
            }
        }

        $this->hydrateChannels();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        $this->authorize('create', SupportTicket::class);
        $this->showCreateForm = true;
        $this->resetValidation();
    }

    public function closeCreateForm(): void
    {
        $this->showCreateForm = false;
        $this->reset(['subject', 'body', 'attachment', 'noPhiConfirmed']);
        $this->resetValidation();
    }

    public function selectTicket(int $ticketId): void
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $this->authorize('view', $ticket);

        $this->selectedTicketId = $ticket->id;
        $this->csatScore = $ticket->csat_score;
        $this->csatComment = (string) ($ticket->csat_comment ?? '');
        $this->reset(['replyBody', 'replyAttachment', 'replyNoPhiConfirmed']);
        $this->resetValidation();
    }

    public function createTicket(CreateSupportTicketAction $action): void
    {
        $this->authorize('create', SupportTicket::class);

        $this->validate([
            'category' => ['required', 'string'],
            'priority' => ['required', 'string'],
            'subject' => ['required', 'string', 'min:5', 'max:180'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:png,jpg,jpeg,webp,pdf'],
        ]);

        if ($this->attachment instanceof UploadedFile && ! $this->noPhiConfirmed) {
            $this->addError('noPhiConfirmed', 'Debes confirmar que el archivo no expone cédulas, nombres ni historias clínicas de pacientes.');

            return;
        }

        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        $roleName = $user->getRoleNames()->first();
        $requestId = $this->contextRequestId !== ''
            ? $this->contextRequestId
            : (string) (request()->attributes->get('request_id') ?? '');
        $routeName = $this->contextRoute !== '' ? $this->contextRoute : 'support.index';
        $browser = Str::limit((string) request()->userAgent(), 160, '');

        $ticket = $action->handle(
            tenant: $tenant,
            requester: $user,
            data: [
                'category' => SupportTicketCategory::from($this->category),
                'priority' => SupportTicketPriority::from($this->priority),
                'source' => SupportTicketSource::tryFrom($this->source) ?? SupportTicketSource::InApp,
                'subject' => $this->subject,
                'body' => $this->body,
                'context_route' => $routeName,
                'context_role' => is_string($roleName) ? $roleName : null,
                'context_request_id' => $requestId !== '' ? $requestId : null,
                'context_browser' => $browser !== '' ? $browser : null,
            ],
            attachment: $this->attachment instanceof UploadedFile ? $this->attachment : null,
            noPhiConfirmed: $this->noPhiConfirmed,
        );

        $this->showCreateForm = false;
        $this->selectedTicketId = $ticket->id;
        $this->reset(['subject', 'body', 'attachment', 'noPhiConfirmed', 'contextRoute', 'contextRequestId']);
        $this->source = SupportTicketSource::InApp->value;

        Flux::toast(heading: 'Ticket creado', text: sprintf('Se registró %s.', $ticket->ticket_number), variant: 'success');
    }

    public function sendReply(ReplySupportTicketAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('reply', $ticket);

        $this->validate([
            'replyBody' => ['required', 'string', 'min:3', 'max:5000'],
            'replyAttachment' => ['nullable', 'file', 'max:5120', 'mimes:png,jpg,jpeg,webp,pdf'],
        ]);

        if ($this->replyAttachment instanceof UploadedFile && ! $this->replyNoPhiConfirmed) {
            $this->addError('replyNoPhiConfirmed', 'Debes confirmar que el adjunto no contiene PHI de pacientes.');

            return;
        }

        /** @var User $user */
        $user = auth()->user();

        $action->handle(
            ticket: $ticket,
            author: $user,
            body: $this->replyBody,
            isFromLandlord: false,
            isInternalNote: false,
            attachment: $this->replyAttachment instanceof UploadedFile ? $this->replyAttachment : null,
            noPhiConfirmed: $this->replyNoPhiConfirmed,
        );

        $this->reset(['replyBody', 'replyAttachment', 'replyNoPhiConfirmed']);
        unset($this->selectedTicket);

        Flux::toast(heading: 'Respuesta enviada', text: 'Tu mensaje fue agregado al ticket.', variant: 'success');
    }

    public function submitCsat(int $score, SubmitSupportCsatAction $action): void
    {
        $ticket = $this->selectedTicket();

        if (! $ticket instanceof SupportTicket) {
            return;
        }

        $this->authorize('rateCsat', $ticket);

        $this->csatScore = $score;
        $action->handle($ticket, $score, $this->csatComment);
        unset($this->selectedTicket);

        Flux::toast(heading: 'Gracias por tu calificación', text: 'Tu evaluación quedó registrada sin datos clínicos.', variant: 'success');
    }

    public function submitNps(int $score, SubmitSupportNpsAction $action): void
    {
        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        $this->npsScore = $score;
        $action->handle($tenant, $user, $score, $this->npsComment);
        unset($this->currentQuarterNps);

        Flux::toast(heading: 'NPS registrado', text: 'Gracias por evaluar Clinica Core este trimestre.', variant: 'success');
    }

    /**
     * @return Collection<int, HelpArticle>
     */
    #[Computed]
    public function helpArticles(): Collection
    {
        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        return app(ContextualHelpService::class)->forContext(
            tenant: $tenant,
            user: $user,
            search: $this->helpSearch,
        );
    }

    /**
     * @return array{
     *     completed_count: int,
     *     total_count: int,
     *     percent: int,
     *     steps: array<int, array{key: string, title: string, description: string, completed: bool, route_name: string}>
     * }
     */
    #[Computed]
    public function onboardingChecklist(): array
    {
        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();

        return app(ClinicOnboardingChecklistService::class)->forTenant($tenant);
    }

    #[Computed]
    public function isAdminIps(): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->hasRole(ClinicRole::AdminIps->value);
    }

    #[Computed]
    public function currentQuarterNps(): ?SupportNpsResponse
    {
        /** @var User $user */
        $user = auth()->user();

        return SupportNpsResponse::query()
            ->where('user_id', $user->id)
            ->where('quarter', SubmitSupportNpsAction::currentQuarter())
            ->first();
    }

    public function saveTelegramChannel(SaveTenantSupportChannelAction $action): void
    {
        $this->authorize('manageChannels', SupportTicket::class);
        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        $action->handle($tenant, $user, SupportChannelType::Telegram, [
            'is_enabled' => $this->telegramEnabled,
            'destination' => $this->telegramChatId,
            'bot_token' => $this->telegramBotToken,
            'notify_on_reply' => $this->telegramNotifyReply,
            'notify_on_status_change' => $this->telegramNotifyStatus,
            'notify_on_incident' => $this->telegramNotifyIncident,
        ]);

        $this->telegramBotToken = '';
        unset($this->telegramChannel);
        Flux::toast(heading: 'Canal Telegram guardado', text: 'Preferencias cifradas actualizadas sin PHI.', variant: 'success');
    }

    public function testTelegramChannel(TestTenantSupportChannelAction $action): void
    {
        $this->authorize('manageChannels', SupportTicket::class);
        $channel = $this->telegramChannel();

        if (! $channel instanceof TenantSupportChannel) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();
        $ok = $action->handle($channel, $user);
        unset($this->telegramChannel);

        Flux::toast(
            heading: $ok ? 'Prueba Telegram enviada' : 'Error probando Telegram',
            text: $ok ? 'Verifica el mensaje de prueba en el chat configurado.' : (string) ($channel->refresh()->last_error ?? 'No se pudo enviar.'),
            variant: $ok ? 'success' : 'danger',
        );
    }

    public function saveWhatsAppChannel(SaveTenantSupportChannelAction $action): void
    {
        $this->authorize('manageChannels', SupportTicket::class);
        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        $action->handle($tenant, $user, SupportChannelType::WhatsApp, [
            'is_enabled' => $this->whatsappEnabled,
            'destination' => $this->whatsappPhone,
            'phone_number_id' => $this->whatsappPhoneNumberId,
            'access_token' => $this->whatsappAccessToken,
            'notify_on_reply' => $this->whatsappNotifyReply,
            'notify_on_status_change' => $this->whatsappNotifyStatus,
            'notify_on_incident' => $this->whatsappNotifyIncident,
        ]);

        $this->whatsappAccessToken = '';
        unset($this->whatsappChannel);
        Flux::toast(heading: 'Canal WhatsApp guardado', text: 'Preferencias cifradas actualizadas sin PHI.', variant: 'success');
    }

    public function testWhatsAppChannel(TestTenantSupportChannelAction $action): void
    {
        $this->authorize('manageChannels', SupportTicket::class);
        $channel = $this->whatsappChannel();

        if (! $channel instanceof TenantSupportChannel) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();
        $ok = $action->handle($channel, $user);
        unset($this->whatsappChannel);

        Flux::toast(
            heading: $ok ? 'Prueba WhatsApp enviada' : 'Error probando WhatsApp',
            text: $ok ? 'Verifica el mensaje de prueba en el número configurado.' : (string) ($channel->refresh()->last_error ?? 'No se pudo enviar.'),
            variant: $ok ? 'success' : 'danger',
        );
    }

    public function submitSuggestion(SubmitSupportSuggestionAction $action): void
    {
        $this->authorize('create', SupportTicket::class);
        $this->validate([
            'suggestionCategory' => ['required', 'string'],
            'suggestionTitle' => ['required', 'string', 'min:5', 'max:180'],
            'suggestionDescription' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var Tenant $tenant */
        $tenant = app(TenantContext::class)->get();
        /** @var User $user */
        $user = auth()->user();

        $action->handle(
            tenant: $tenant,
            author: $user,
            category: SupportTicketCategory::from($this->suggestionCategory),
            title: $this->suggestionTitle,
            description: $this->suggestionDescription,
        );

        $this->reset(['suggestionTitle', 'suggestionDescription']);
        unset($this->publicSuggestions);
        Flux::toast(heading: 'Sugerencia enviada', text: 'Quedó en moderación anónima antes de publicarse.', variant: 'success');
    }

    public function toggleSuggestionVote(int $suggestionId, ToggleSupportSuggestionVoteAction $action): void
    {
        $this->authorize('viewAny', SupportTicket::class);
        $suggestion = SupportSuggestion::query()->findOrFail($suggestionId);
        /** @var User $user */
        $user = auth()->user();

        $action->handle($suggestion, $user);
        unset($this->publicSuggestions, $this->votedSuggestionIds);
    }

    #[Computed]
    public function telegramChannel(): ?TenantSupportChannel
    {
        return TenantSupportChannel::query()
            ->where('channel', SupportChannelType::Telegram->value)
            ->first();
    }

    #[Computed]
    public function whatsappChannel(): ?TenantSupportChannel
    {
        return TenantSupportChannel::query()
            ->where('channel', SupportChannelType::WhatsApp->value)
            ->first();
    }

    /**
     * @return Collection<int, SupportSuggestion>
     */
    #[Computed]
    public function publicSuggestions(): Collection
    {
        return SupportSuggestion::query()
            ->whereIn('status', [
                SupportSuggestionStatus::Approved->value,
                SupportSuggestionStatus::Planned->value,
                SupportSuggestionStatus::Shipped->value,
            ])
            ->orderByDesc('votes_count')
            ->latest('id')
            ->limit(30)
            ->get();
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function votedSuggestionIds(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return SupportSuggestionVote::query()
            ->where('user_id', $user->id)
            ->pluck('support_suggestion_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    private function hydrateChannels(): void
    {
        $tg = $this->telegramChannel();

        if ($tg instanceof TenantSupportChannel) {
            $this->telegramEnabled = $tg->is_enabled;
            $this->telegramChatId = (string) ($tg->destination ?? '');
            $this->telegramNotifyReply = $tg->notify_on_reply;
            $this->telegramNotifyStatus = $tg->notify_on_status_change;
            $this->telegramNotifyIncident = $tg->notify_on_incident;
        }

        $wa = $this->whatsappChannel();

        if ($wa instanceof TenantSupportChannel) {
            $this->whatsappEnabled = $wa->is_enabled;
            $this->whatsappPhone = (string) ($wa->destination ?? '');
            $creds = is_array($wa->credentials_encrypted) ? $wa->credentials_encrypted : [];
            $this->whatsappPhoneNumberId = (string) ($creds['phone_number_id'] ?? '');
            $this->whatsappNotifyReply = $wa->notify_on_reply;
            $this->whatsappNotifyStatus = $wa->notify_on_status_change;
            $this->whatsappNotifyIncident = $wa->notify_on_incident;
        }
    }

    public function exportHistoryCsv(): StreamedResponse
    {
        $this->authorize('exportHistory', SupportTicket::class);

        $rows = SupportTicket::query()
            ->with('requester:id,name')
            ->latest('id')
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, ['Ticket', 'Fecha UTC', 'Solicitante', 'Categoría', 'Prioridad', 'Estado', 'Asunto', 'CSAT']);

            foreach ($rows as $ticket) {
                fputcsv($output, [
                    $ticket->ticket_number,
                    $ticket->created_at?->toIso8601String() ?? '',
                    $ticket->requester->name,
                    $ticket->category->label(),
                    $ticket->priority->label(),
                    $ticket->status->label(),
                    $ticket->subject,
                    $ticket->csat_score !== null ? (string) $ticket->csat_score : '',
                ]);
            }

            fclose($output);
        }, 'soporte-clinica-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function attachmentDownloadUrl(SupportTicketAttachment $attachment): string
    {
        return app(SupportAttachmentService::class)->signedTenantDownloadUrl($attachment);
    }

    /**
     * @return LengthAwarePaginator<int, SupportTicket>
     */
    #[Computed]
    public function tickets(): LengthAwarePaginator
    {
        $query = $this->scopedQuery()->with('requester:id,name');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('ticket_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('context_request_id', 'like', $term);
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return $query->latest('id')->paginate(10);
    }

    #[Computed]
    public function selectedTicket(): ?SupportTicket
    {
        if ($this->selectedTicketId === null) {
            return null;
        }

        return $this->scopedQuery()
            ->with([
                'requester:id,name',
                'publicMessages.author:id,name',
                'publicMessages.attachments',
            ])
            ->find($this->selectedTicketId);
    }

    /**
     * @return Builder<SupportTicket>
     */
    private function scopedQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();
        $policy = app(SupportTicketPolicy::class);

        $query = SupportTicket::query();

        if (! $policy->canViewAllTenantTickets($user)) {
            $query->where('requester_user_id', $user->id);
        }

        return $query;
    }
};
