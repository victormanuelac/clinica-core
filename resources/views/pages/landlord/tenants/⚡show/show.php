<?php

declare(strict_types=1);

use App\Actions\Landlord\AssignOrChangeTenantPlanAction;
use App\Actions\Landlord\DeleteEmptyTenantAction;
use App\Actions\Landlord\EmitSaasInvoiceAction;
use App\Actions\Landlord\ManageTenantAdminAction;
use App\Actions\Landlord\RecordSaasInvoicePaymentAction;
use App\Actions\Landlord\TransitionTenantStatusAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\ClinicRole;
use App\Enums\TenantStatus;
use App\Models\LandlordAuditLog;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\Landlord\LandlordMetricsService;
use App\Services\Tenancy\TenantFeatureService;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Ficha 360° de Clínica · Landlord')] class extends Component
{
    public Tenant $tenant;

    #[Url(as: 'tab')]
    public string $activeTab = 'resumen';

    public ?string $oneTimePasswordEmail = null;

    public ?string $oneTimePasswordValue = null;

    public bool $showPlanForm = false;

    public string $plan_id = '';

    public string $plan_cycle = 'monthly';

    public string $plan_mode = 'fluvia_auto';

    public string $plan_timing = 'immediate';

    public string $plan_price_agreed = '';

    public string $plan_grace_override = '';

    public bool $plan_auto_suspend = true;

    public string $override_max_users = '';

    public string $override_max_professionals = '';

    public string $override_max_consulting_rooms = '';

    public bool $showNewAdminForm = false;

    public string $newAdminName = '';

    public string $newAdminEmail = '';

    public string $statusReason = '';

    public string $confirmDeleteSubdomain = '';

    public function mount(): void
    {
        $this->authorize('view', $this->tenant);

        /** @var array{email?: string, password?: string}|null $flashed */
        $flashed = session('landlord_onetime_password');

        if (is_array($flashed) && isset($flashed['email'], $flashed['password'])) {
            $this->oneTimePasswordEmail = $flashed['email'];
            $this->oneTimePasswordValue = $flashed['password'];
        }

        $this->hydratePlanForm();
    }

    public function dismissOneTimePassword(): void
    {
        $this->oneTimePasswordEmail = null;
        $this->oneTimePasswordValue = null;
    }

    public function saveSubscription(AssignOrChangeTenantPlanAction $action): void
    {
        $this->authorize('update', $this->tenant);

        $validated = $this->validate([
            'plan_id' => ['required', 'integer', 'exists:saas_plans,id'],
            'plan_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'plan_mode' => ['required', Rule::enum(BillingMode::class)],
            'plan_timing' => ['required', Rule::in(['immediate', 'next_cycle'])],
            'plan_price_agreed' => ['nullable', 'numeric', 'min:0'],
            'plan_grace_override' => ['nullable', 'integer', 'min:0', 'max:60'],
            'plan_auto_suspend' => ['boolean'],
            'override_max_users' => ['nullable', 'integer', 'min:1'],
            'override_max_professionals' => ['nullable', 'integer', 'min:1'],
            'override_max_consulting_rooms' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($this->tenant, [
            'saas_plan_id' => (int) $validated['plan_id'],
            'billing_cycle' => $validated['plan_cycle'],
            'billing_mode' => $validated['plan_mode'],
            'apply_timing' => $validated['plan_timing'],
            'price_agreed_cop' => $validated['plan_price_agreed'] ?? null,
            'grace_days_override' => $validated['plan_grace_override'] ?? null,
            'auto_suspend' => (bool) ($validated['plan_auto_suspend'] ?? true),
            'quota_overrides' => [
                'max_users' => $validated['override_max_users'] ?? null,
                'max_professionals' => $validated['override_max_professionals'] ?? null,
                'max_consulting_rooms' => $validated['override_max_consulting_rooms'] ?? null,
            ],
        ], $user);

        $this->tenant->refresh();
        $this->showPlanForm = false;
        $this->hydratePlanForm();

        Flux::toast(variant: 'success', text: 'Suscripción y plan SaaS actualizados.');
    }

    public function emitInvoiceNow(EmitSaasInvoiceAction $action): void
    {
        $this->authorize('update', $this->tenant);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle(
            tenant: $this->tenant,
            actor: $actor,
            customIdempotencyKey: sprintf('saas-manual-%d-%s', $this->tenant->id, now()->format('YmdHis')),
        );

        Flux::toast(variant: 'success', text: 'Factura SaaS creada y encolada para emisión en Fluvia ERP.');
    }

    public function confirmInvoicePaid(int $invoiceId, RecordSaasInvoicePaymentAction $action): void
    {
        $this->authorize('update', $this->tenant);

        $invoice = SaasInvoice::query()
            ->where('tenant_id', $this->tenant->id)
            ->findOrFail($invoiceId);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle(
            invoice: $invoice,
            markFullPaid: true,
            paymentReference: 'manual-360-'.now()->format('YmdHis'),
            actor: $actor,
            source: 'user',
        );

        $this->tenant->refresh();

        Flux::toast(variant: 'success', text: 'Pago registrado. Estado de clínica y suscripción actualizados.');
    }

    public function provisionAdmin(ManageTenantAdminAction $action): void
    {
        $this->authorize('manageAdmins', $this->tenant);

        $validated = $this->validate([
            'newAdminName' => ['required', 'string', 'max:160'],
            'newAdminEmail' => ['required', 'email', 'max:190'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $result = $action->provisionAdmin($this->tenant, $validated['newAdminName'], $validated['newAdminEmail'], $actor);

        if ($result['generated_password'] !== null) {
            $this->oneTimePasswordEmail = $result['user']->email;
            $this->oneTimePasswordValue = $result['generated_password'];
        }

        $this->reset(['newAdminName', 'newAdminEmail', 'showNewAdminForm']);

        Flux::toast(variant: 'success', text: 'Administrador IPS configurado para esta clínica.');
    }

    public function resetAdminPassword(int $userId, ManageTenantAdminAction $action): void
    {
        $this->authorize('manageAdmins', $this->tenant);

        $target = User::query()->findOrFail($userId);
        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $password = $action->resetPassword($this->tenant, $target, $actor);
        $this->oneTimePasswordEmail = $target->email;
        $this->oneTimePasswordValue = $password;

        Flux::toast(variant: 'success', text: 'Nueva contraseña aleatoria generada (visible una única vez).');
    }

    public function toggleAdminMembership(int $userId, ManageTenantAdminAction $action): void
    {
        $this->authorize('manageAdmins', $this->tenant);

        $target = User::query()->findOrFail($userId);
        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $active = $action->toggleMembership($this->tenant, $target, $actor);

        Flux::toast(
            variant: 'success',
            text: $active ? 'Membresía del administrador reactivada.' : 'Membresía del administrador desactivada en esta clínica.',
        );
    }

    public function suspendTenant(TransitionTenantStatusAction $action): void
    {
        $this->authorize('transitionStatus', $this->tenant);

        $validated = $this->validate([
            'statusReason' => ['required', 'string', 'max:255'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $this->tenant = $action->handle($this->tenant, TenantStatus::Suspended, $actor, $validated['statusReason'], byBilling: false);
        $this->statusReason = '';

        Flux::toast(variant: 'warning', text: 'Clínica suspendida. HCE intacta y acceso bloqueado (423).');
    }

    public function reactivateTenant(TransitionTenantStatusAction $action): void
    {
        $this->authorize('transitionStatus', $this->tenant);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $this->tenant = $action->handle($this->tenant, TenantStatus::Active, $actor);

        Flux::toast(variant: 'success', text: 'Clínica reactivada correctamente.');
    }

    public function archiveTenant(TransitionTenantStatusAction $action): void
    {
        $this->authorize('archive', $this->tenant);

        $validated = $this->validate([
            'statusReason' => ['required', 'string', 'max:255'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $this->tenant = $action->handle($this->tenant, TenantStatus::Archived, $actor, $validated['statusReason'], byBilling: false);
        $this->statusReason = '';

        Flux::toast(variant: 'warning', text: 'Clínica archivada en custodia legal (Res. 1995/1999).');
    }

    public function deleteEmptyTenant(DeleteEmptyTenantAction $action): void
    {
        $this->authorize('deleteEmpty', $this->tenant);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($this->tenant, $this->confirmDeleteSubdomain, $actor);

        $this->redirectRoute('landlord.tenants.index', navigate: true);
    }

    #[Computed]
    public function subscription(): ?TenantSubscription
    {
        return $this->tenant->currentSubscription()->with(['plan', 'pendingPlan'])->first();
    }

    /**
     * @return array{
     *     users: array{used: int, limit: int|null, exceeded: bool},
     *     professionals: array{used: int, limit: int|null, exceeded: bool},
     *     consulting_rooms: array{used: int, limit: int|null, exceeded: bool},
     * }
     */
    #[Computed]
    public function quotas(): array
    {
        return app(TenantQuotaService::class)->summaryForTenant($this->tenant);
    }

    /**
     * @return array<string, bool>
     */
    #[Computed]
    public function effectiveFeatures(): array
    {
        return app(TenantFeatureService::class)->effectiveFeatures($this->tenant);
    }

    /**
     * @return array{
     *     monthly_encounters: int,
     *     pending_rips_without_cuv: int,
     *     active_contracts: int,
     *     connected_google_calendars: int,
     *     fluvia_connected: bool,
     *     fluvia_failed_24h: int,
     *     has_clinical_records: bool,
     * }
     */
    #[Computed]
    public function operational(): array
    {
        return app(LandlordMetricsService::class)->tenantOperationalSummary($this->tenant);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function clinicAdmins(): Collection
    {
        return app(TenantContext::class)->runForTenant($this->tenant, function (): Collection {
            $users = $this->tenant->users()->orderBy('users.name')->get();

            return $users->filter(static fn (User $u): bool => $u->hasRole(ClinicRole::AdminIps->value))->values();
        });
    }

    /**
     * @return Collection<int, SaasPlan>
     */
    #[Computed]
    public function activePlans(): Collection
    {
        return SaasPlan::query()->active()->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, SaasInvoice>
     */
    #[Computed]
    public function saasInvoices(): Collection
    {
        return SaasInvoice::query()
            ->with('plan')
            ->where('tenant_id', $this->tenant->id)
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /**
     * @return Collection<int, LandlordAuditLog>
     */
    #[Computed]
    public function auditLogs(): Collection
    {
        return LandlordAuditLog::query()
            ->with('actor')
            ->where('target_tenant_id', $this->tenant->id)
            ->latest('occurred_at')
            ->limit(40)
            ->get();
    }

    private function hydratePlanForm(): void
    {
        $sub = $this->tenant->currentSubscription()->first();

        if (! $sub instanceof TenantSubscription) {
            $default = SaasPlan::query()->active()->orderBy('sort_order')->first();
            $this->plan_id = $default instanceof SaasPlan ? (string) $default->id : '';

            return;
        }

        $this->plan_id = (string) $sub->saas_plan_id;
        $this->plan_cycle = $sub->billing_cycle->value;
        $this->plan_mode = $sub->billing_mode->value;
        $this->plan_price_agreed = $sub->price_agreed_cop;
        $this->plan_grace_override = $sub->grace_days_override !== null ? (string) $sub->grace_days_override : '';
        $this->plan_auto_suspend = $sub->auto_suspend;
        $overrides = $sub->quota_overrides ?? [];
        $this->override_max_users = isset($overrides['max_users']) ? (string) $overrides['max_users'] : '';
        $this->override_max_professionals = isset($overrides['max_professionals']) ? (string) $overrides['max_professionals'] : '';
        $this->override_max_consulting_rooms = isset($overrides['max_consulting_rooms']) ? (string) $overrides['max_consulting_rooms'] : '';
    }
};
