<?php

declare(strict_types=1);

use App\Actions\Integrations\RetryErpSyncLogAction;
use App\Actions\Integrations\SaveErpConnectionAction;
use App\Actions\Integrations\TestFluviaConnectionAction;
use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Actions\Rips\IssueHealthInvoiceAction;
use App\Actions\Rips\IssueRipsAdjustmentNoteAction;
use App\Actions\Rips\QueueRipsForMuvAction;
use App\Actions\Rips\RequeueRipsTransmissionAction;
use App\Enums\ClinicPermission;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Rips\ColombianBusinessCalendar;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('FEV-RIPS Resolución 948 / 2026')] class extends Component
{
    public string $encounter_id = '';

    public string $operation_type = 'fev_rips';

    public string $note_number = '';

    public string $invoice_subtotal = '';

    public string $user_type_code = '';

    public string $siras_registration_number = '';

    public ?int $selectedTransmissionId = null;

    public string $rsCie11Code = '';

    public string $rsCie11Name = '';

    public string $rsCupsCode = '';

    public string $rsSiras = '';

    public string $rsAuthorization = '';

    public bool $showErpForm = false;

    public string $erp_base_url = '';

    public string $erp_tenant_host = '';

    public string $erp_api_token = '';

    public string $erp_webhook_secret = '';

    public bool $erp_is_active = true;

    public function mount(): void
    {
        $this->authorize('viewAny', RipsTransmission::class);
    }

    public function generatePrevalidation(
        GenerateAndPrevalidateRipsAction $action,
        IssueHealthInvoiceAction $invoiceIssuer,
    ): void {
        $this->authorize('create', RipsTransmission::class);

        $validated = $this->validate([
            'encounter_id' => ['required', 'integer'],
            'operation_type' => ['required', 'string'],
            'note_number' => ['nullable', 'string', 'max:20'],
            'user_type_code' => ['nullable', Rule::in(array_keys(RipsReference::table('user_types')))],
            'siras_registration_number' => ['nullable', 'string', 'max:40'],
            'invoice_subtotal' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $encounter = ClinicalEncounter::query()->findOrFail((int) $validated['encounter_id']);
        $operationType = RipsOperationType::from($validated['operation_type']);
        $userType = ($validated['user_type_code'] ?? '') !== '' ? (string) $validated['user_type_code'] : null;
        $siras = trim((string) ($validated['siras_registration_number'] ?? ''));
        $invoice = $encounter->healthInvoices()->latest('id')->first();

        if ($operationType === RipsOperationType::FevRips && ! $invoice instanceof HealthInvoice) {
            $subtotal = $validated['invoice_subtotal'] ?? null;
            $invoice = $invoiceIssuer->handle(
                $encounter,
                $user,
                $subtotal !== null && $subtotal !== '' ? (float) $subtotal : null,
                $userType,
            );
        }

        $transmission = $action->handle(
            encounter: $encounter,
            operationType: $operationType,
            actor: $user,
            invoice: $invoice,
            noteNumber: ($validated['note_number'] ?? '') !== '' ? trim((string) $validated['note_number']) : null,
            overrides: [
                'user_type_code' => $userType,
                'siras_registration_number' => $siras !== '' ? $siras : null,
            ],
        );

        $this->reset(['note_number', 'user_type_code', 'siras_registration_number']);

        Flux::toast(
            variant: $transmission->validationErrors->isEmpty() ? 'success' : 'warning',
            text: $transmission->validationErrors->isEmpty()
                ? 'FEV-Salud y JSON RIPS pre-validados sin inconsistencias.'
                : 'JSON RIPS generado con inconsistencias detectadas antes de radicar.',
        );
    }

    public function submitToMuv(int $transmissionId, QueueRipsForMuvAction $queuer): void
    {
        $transmission = RipsTransmission::query()->findOrFail($transmissionId);
        $this->authorize('update', $transmission);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $updated = $queuer->handle($transmission, $user);

        Flux::toast(
            variant: $updated->muv_status === MuvStatus::Validated ? 'success' : ($updated->muv_status === MuvStatus::Queued ? 'info' : 'warning'),
            text: match ($updated->muv_status) {
                MuvStatus::Validated => 'Validado en MUV con CUV '.$updated->cuv_code,
                MuvStatus::Queued => 'Paquete encolado hacia la API del MUV vía Redis/Horizon.',
                default => 'El MUV rechazó el paquete; revise los errores traducidos.',
            },
        );
    }

    public function queuePendingPrevalidated(QueueRipsForMuvAction $queuer): void
    {
        $this->authorize('create', RipsTransmission::class);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $pending = RipsTransmission::query()
            ->where('muv_status', MuvStatus::Prevalidated)
            // Los RIPS sin factura exigen decisión explícita: el borrador automático podría facturarse después.
            ->where('operation_type', '!=', RipsOperationType::RipsSinFactura)
            ->orderBy('id')
            ->limit(25)
            ->get();

        $processed = 0;

        foreach ($pending as $transmission) {
            try {
                $queuer->handle($transmission, $user);
                $processed++;
            } catch (ValidationException $exception) {
                $this->addError('encounter_id', $exception->getMessage());
            }
        }

        Flux::toast(
            variant: $processed > 0 ? 'success' : 'info',
            text: $processed > 0
                ? sprintf('Se procesaron %d transmisiones pre-validadas hacia el MUV.', $processed)
                : 'No hay transmisiones con factura pendientes. Los RIPS sin factura se envían uno a uno.',
        );
    }

    public function inspectTransmissionErrors(int $transmissionId): void
    {
        $transmission = RipsTransmission::query()->findOrFail($transmissionId);
        $this->authorize('view', $transmission);

        $this->selectedTransmissionId = $transmission->id;
        $this->reset(['rsCie11Code', 'rsCie11Name', 'rsCupsCode', 'rsSiras', 'rsAuthorization']);
        $this->dispatch('open-stark-modal', 'muv-error-modal');
    }

    public function issueAdjustmentNote(IssueRipsAdjustmentNoteAction $action): void
    {
        if ($this->selectedTransmissionId === null) {
            return;
        }

        $base = RipsTransmission::query()->findOrFail($this->selectedTransmissionId);
        $this->authorize('update', $base);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $validated = $this->validate([
            'rsCie11Code' => ['nullable', 'string', 'max:24'],
            'rsCie11Name' => ['nullable', 'string', 'max:255'],
            'rsCupsCode' => ['nullable', 'string', 'max:16'],
            'rsSiras' => ['nullable', 'string', 'max:40'],
            'rsAuthorization' => ['nullable', 'string', 'max:40'],
        ]);

        $overrides = [
            'cie11_code' => $validated['rsCie11Code'] !== '' ? strtoupper(trim((string) $validated['rsCie11Code'])) : null,
            'cie11_name' => $validated['rsCie11Name'] !== '' ? trim((string) $validated['rsCie11Name']) : null,
            'cups_code' => $validated['rsCupsCode'] !== '' ? trim((string) $validated['rsCupsCode']) : null,
            'siras_registration_number' => $validated['rsSiras'] !== '' ? trim((string) $validated['rsSiras']) : null,
            'authorization_number' => $validated['rsAuthorization'] !== '' ? trim((string) $validated['rsAuthorization']) : null,
        ];

        $note = $action->handle($base, $user, true, $overrides);

        $this->selectedTransmissionId = null;
        $this->reset(['rsCie11Code', 'rsCie11Name', 'rsCupsCode', 'rsSiras', 'rsAuthorization']);
        $this->dispatch('close-stark-modal', 'muv-error-modal');

        Flux::toast(
            variant: $note->muv_status === MuvStatus::Validated ? 'success' : 'info',
            text: sprintf('Nota de Ajuste %s procesada (%s) sin alterar la factura DIAN.', $note->note_number ?? 'NA', $note->muv_status->label()),
        );
    }

    public function requeueTransmission(int $transmissionId, RequeueRipsTransmissionAction $action): void
    {
        $transmission = RipsTransmission::query()->findOrFail($transmissionId);
        $this->authorize('update', $transmission);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $updated = $action->handle($transmission, $user);

        Flux::toast(
            variant: $updated->muv_status === MuvStatus::Validated ? 'success' : 'warning',
            text: sprintf('Reproceso individual completado: %s.', $updated->muv_status->label()),
        );
    }

    public function testFluviaConnection(TestFluviaConnectionAction $action): void
    {
        $this->authorize('viewAny', RipsTransmission::class);

        $result = $action->handle();

        Flux::toast(
            variant: $result['ok'] ? 'success' : 'warning',
            text: $result['message'],
        );
    }

    public function retryErpSync(int $logId, RetryErpSyncLogAction $action): void
    {
        $this->authorize('create', RipsTransmission::class);

        $log = ErpSyncLog::query()->findOrFail($logId);
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($log, $user);

        Flux::toast(variant: 'info', text: 'Evento reencolado hacia Fluvia ERP preservando Idempotency-Key.');
    }

    public function openErpConnectionForm(): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->can(ClinicPermission::TenantSettingsManage->value)) {
            abort(403);
        }

        $connection = $this->erpConnection();
        $this->erp_base_url = $connection instanceof ErpConnection ? $connection->base_url : '';
        $this->erp_tenant_host = $connection instanceof ErpConnection ? $connection->tenant_host : '';
        $this->erp_api_token = '';
        $this->erp_webhook_secret = '';
        $this->erp_is_active = $connection instanceof ErpConnection ? $connection->is_active : true;
        $this->showErpForm = ! $this->showErpForm;
    }

    public function saveErpConnection(SaveErpConnectionAction $action): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->can(ClinicPermission::TenantSettingsManage->value)) {
            abort(403);
        }

        $existing = $this->erpConnection();

        $validated = $this->validate([
            'erp_base_url' => ['required', 'url', 'max:255'],
            'erp_tenant_host' => ['required', 'string', 'max:255'],
            'erp_api_token' => [$existing === null ? 'required' : 'nullable', 'string', 'max:512'],
            'erp_webhook_secret' => ['nullable', 'string', 'max:512'],
            'erp_is_active' => ['boolean'],
        ]);

        $action->handle([
            'base_url' => $validated['erp_base_url'],
            'tenant_host' => $validated['erp_tenant_host'],
            'api_token' => $validated['erp_api_token'] ?? null,
            'webhook_secret' => $validated['erp_webhook_secret'] ?? null,
            'is_active' => (bool) ($validated['erp_is_active'] ?? true),
        ], $user);

        $this->showErpForm = false;
        $this->reset(['erp_api_token', 'erp_webhook_secret']);
        unset($this->erpConnection);

        Flux::toast(variant: 'success', text: 'Configuración de conexión con Fluvia ERP guardada.');
    }

    #[Computed]
    public function erpConnection(): ?ErpConnection
    {
        return ErpConnection::query()->first();
    }

    /**
     * @return array{validated: int, rejected: int, at_risk: int, dian_accepted: int}
     */
    #[Computed]
    public function kpis(): array
    {
        $pendingTransmissions = RipsTransmission::query()
            ->with(['healthInvoice'])
            ->whereNotIn('muv_status', MuvStatus::settled())
            ->get();
        $atRisk = 0;

        foreach ($pendingTransmissions as $transmission) {
            $semaphore = $this->semaphoreFor($transmission);

            if ($semaphore !== null && in_array($semaphore['tier'], ['orange', 'red'], true)) {
                $atRisk++;
            }
        }

        return [
            'validated' => RipsTransmission::query()->where('muv_status', MuvStatus::Validated)->count(),
            'rejected' => RipsTransmission::query()->where('muv_status', MuvStatus::Rejected)->count(),
            'at_risk' => $atRisk,
            'dian_accepted' => HealthInvoice::query()->where('dian_status', DianInvoiceStatus::Accepted)->count(),
        ];
    }

    /**
     * @return array{total: int, elapsed: int, remaining: int, tier: string, badge_variant: string, label: string}|null
     */
    public function semaphoreFor(RipsTransmission $transmission): ?array
    {
        $invoice = $transmission->healthInvoice;
        $calendar = app(ColombianBusinessCalendar::class);

        if ($invoice !== null && $invoice->due_radication_date !== null) {
            return $calendar->semaphoreStatus($invoice->due_radication_date);
        }

        $createdAt = $transmission->created_at;

        if ($createdAt !== null) {
            $dueDate = $calendar->addBusinessDays(
                CarbonImmutable::instance($createdAt)->setTimezone($this->displayTimezone()),
                (int) config('clinica.rips.radication_business_days', 22),
            );

            return $calendar->semaphoreStatus($dueDate);
        }

        return null;
    }

    #[Computed]
    public function selectedTransmission(): ?RipsTransmission
    {
        if ($this->selectedTransmissionId === null) {
            return null;
        }

        return RipsTransmission::query()
            ->with(['healthInvoice', 'encounter', 'validationErrors'])
            ->find($this->selectedTransmissionId);
    }

    /**
     * @return Collection<int, ClinicalEncounter>
     */
    #[Computed]
    public function encounters(): Collection
    {
        return ClinicalEncounter::query()
            ->with(['patient', 'payerContract', 'healthInvoices'])
            ->where('status', EncounterStatus::ClosedSigned)
            ->latest('opened_at')
            ->limit(60)
            ->get();
    }

    /**
     * @return Collection<int, RipsTransmission>
     */
    #[Computed]
    public function transmissions(): Collection
    {
        return RipsTransmission::query()
            ->with(['encounter.patient', 'healthInvoice.payerContract', 'validationErrors'])
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, ErpSyncLog>
     */
    #[Computed]
    public function erpLogs(): Collection
    {
        return ErpSyncLog::query()
            ->latest('id')
            ->limit(15)
            ->get();
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }
};
