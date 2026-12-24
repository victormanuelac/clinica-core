<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Actions\Tenancy\ProvisionTenantAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\LandlordAuditAction;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Jobs\Landlord\SyncTenantCustomerToFluviaSaasJob;
use App\Models\ClinicScheduleSetting;
use App\Models\LandlordBillingConnection;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class CreateTenantFromLandlordAction
{
    public function __construct(
        private ProvisionTenantAction $provisioner,
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Aprovisiona un nuevo cliente/clínica con su suscripción SaaS y Administrador IPS inicial.
     *
     * @param  array{
     *     name: string,
     *     nit: string,
     *     reps_code?: string|null,
     *     subdomain: string,
     *     timezone?: string,
     *     city?: string|null,
     *     contact_name?: string|null,
     *     contact_email?: string|null,
     *     billing_email?: string|null,
     *     contact_phone?: string|null,
     *     internal_notes?: string|null,
     *     saas_plan_id: int,
     *     billing_cycle: string|BillingCycle,
     *     billing_mode: string|BillingMode,
     *     activation_mode?: string,
     *     price_agreed_cop?: string|int|float|null,
     *     trial_days?: int|null,
     *     grace_days_override?: int|string|null,
     *     auto_suspend?: bool,
     *     admin_name: string,
     *     admin_email: string,
     * }  $data
     * @return array{tenant: Tenant, subscription: TenantSubscription, admin: User, generated_password: string|null}
     */
    public function handle(array $data, User $actor): array
    {
        $subdomain = Str::lower(trim($data['subdomain']));
        $nit = trim($data['nit']);
        $repsCode = isset($data['reps_code']) && trim((string) $data['reps_code']) !== '' ? trim((string) $data['reps_code']) : null;
        $adminEmail = Str::lower(trim($data['admin_email']));
        $adminName = trim($data['admin_name']);

        $this->validateSubdomain($subdomain);

        if ($repsCode !== null && preg_match('/^\d{12}$/', $repsCode) !== 1) {
            throw ValidationException::withMessages([
                'reps_code' => 'El código de habilitación REPS debe tener exactamente 12 dígitos numéricos.',
            ]);
        }

        if ($nit === '') {
            throw ValidationException::withMessages([
                'nit' => 'El NIT institucional es obligatorio.',
            ]);
        }

        $plan = SaasPlan::query()->active()->find($data['saas_plan_id']);

        if (! $plan instanceof SaasPlan) {
            throw ValidationException::withMessages([
                'saas_plan_id' => 'Debe seleccionar un plan SaaS activo.',
            ]);
        }

        $cycle = $data['billing_cycle'] instanceof BillingCycle
            ? $data['billing_cycle']
            : BillingCycle::from($data['billing_cycle']);

        $mode = $data['billing_mode'] instanceof BillingMode
            ? $data['billing_mode']
            : BillingMode::from($data['billing_mode']);

        $activationMode = (string) ($data['activation_mode'] ?? 'trial');

        if (! in_array($activationMode, ['trial', 'pending_payment', 'immediate'], true)) {
            $activationMode = 'trial';
        }

        return DB::transaction(function () use (
            $data,
            $actor,
            $subdomain,
            $nit,
            $repsCode,
            $adminEmail,
            $adminName,
            $plan,
            $cycle,
            $mode,
            $activationMode,
        ): array {
            if (Tenant::query()->where('subdomain', $subdomain)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'subdomain' => sprintf('El subdominio "%s" ya está en uso por otra clínica.', $subdomain),
                ]);
            }

            if (Tenant::query()->where('nit', $nit)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'nit' => sprintf('Ya existe una clínica registrada con el NIT "%s".', $nit),
                ]);
            }

            $generatedPassword = null;
            $admin = User::query()->where('email', $adminEmail)->first();

            if (! $admin instanceof User) {
                $generatedPassword = Str::password(24);
                $admin = User::query()->create([
                    'name' => $adminName !== '' ? $adminName : 'Administrador IPS',
                    'email' => $adminEmail,
                    'password' => Hash::make($generatedPassword),
                ]);
                $admin->forceFill(['email_verified_at' => now()])->save();
            }

            $tenant = $this->provisioner->handle([
                'name' => trim($data['name']),
                'nit' => $nit,
                'reps_code' => $repsCode,
                'subdomain' => $subdomain,
                'timezone' => ($data['timezone'] ?? '') !== '' ? (string) $data['timezone'] : (string) config('clinica.display_timezone', 'America/Bogota'),
            ], $admin, recordTenantAudit: false);

            $now = now()->utc();
            $trialDays = max(0, (int) ($data['trial_days'] ?? $plan->trial_days));

            [$tenantStatus, $subStatus, $suspendedByBilling] = match ($activationMode) {
                'pending_payment' => [TenantStatus::Suspended, SubscriptionStatus::PendingActivation, true],
                'immediate' => [TenantStatus::Active, SubscriptionStatus::Active, false],
                default => $trialDays > 0
                    ? [TenantStatus::Trial, SubscriptionStatus::Trialing, false]
                    : [TenantStatus::Active, SubscriptionStatus::Active, false],
            };

            $tenant->update([
                'status' => $tenantStatus,
                'is_active' => $tenantStatus->isActiveFlag(),
                'suspended_by_billing' => $suspendedByBilling,
                'suspended_at' => $tenantStatus === TenantStatus::Suspended ? $now : null,
                'suspension_reason' => $tenantStatus === TenantStatus::Suspended ? 'Pendiente de confirmación de pago inicial en Fluvia' : null,
                'city' => $this->nullableTrim($data['city'] ?? null),
                'contact_name' => $this->nullableTrim($data['contact_name'] ?? null) ?? $admin->name,
                'contact_email' => $this->nullableTrim($data['contact_email'] ?? null) ?? $admin->email,
                'billing_email' => $this->nullableTrim($data['billing_email'] ?? null) ?? $this->nullableTrim($data['contact_email'] ?? null) ?? $admin->email,
                'contact_phone' => $this->nullableTrim($data['contact_phone'] ?? null),
                'internal_notes' => $this->nullableTrim($data['internal_notes'] ?? null),
            ]);

            ClinicScheduleSetting::resolveForCurrentTenant($tenant->id);

            $agreedPrice = isset($data['price_agreed_cop']) && $data['price_agreed_cop'] !== ''
                ? number_format(max(0.0, (float) $data['price_agreed_cop']), 2, '.', '')
                : ($mode === BillingMode::ManualCourtesy ? '0.00' : $plan->priceForCycle($cycle));

            $trialEndsAt = $subStatus === SubscriptionStatus::Trialing ? $now->addDays($trialDays) : null;
            $periodStart = $now;
            $periodEnd = $trialEndsAt ?? $now->addMonths($cycle->months());
            $rawGraceOverride = $data['grace_days_override'] ?? null;
            $graceOverride = $rawGraceOverride !== null && $rawGraceOverride !== '' ? max(0, (int) $rawGraceOverride) : null;

            $subscription = TenantSubscription::query()->create([
                'tenant_id' => $tenant->id,
                'saas_plan_id' => $plan->id,
                'billing_cycle' => $cycle,
                'billing_mode' => $mode,
                'status' => $subStatus,
                'price_agreed_cop' => $agreedPrice,
                'grace_days_override' => $graceOverride,
                'auto_suspend' => (bool) ($data['auto_suspend'] ?? ($mode === BillingMode::FluviaAuto)),
                'starts_at' => $now,
                'trial_ends_at' => $trialEndsAt,
                'current_period_start' => $periodStart,
                'current_period_end' => $periodEnd,
                'next_billing_at' => $mode === BillingMode::FluviaAuto ? $periodEnd : null,
            ]);

            $this->auditLog->handle(
                action: LandlordAuditAction::TenantCreate,
                auditable: $tenant,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'plan_code' => $plan->code,
                    'billing_cycle' => $cycle->value,
                    'billing_mode' => $mode->value,
                    'status' => $tenantStatus->value,
                    'admin_user_id' => $admin->id,
                ],
            );

            $billingConnection = LandlordBillingConnection::activeFluvia();

            if ($mode === BillingMode::FluviaAuto && $billingConnection instanceof LandlordBillingConnection && $billingConnection->canDispatch()) {
                SyncTenantCustomerToFluviaSaasJob::dispatch(
                    $tenant->id,
                    'saas-cli-'.$tenant->id.'-'.now()->timestamp,
                )->afterCommit();
            }

            return [
                'tenant' => $tenant->refresh(),
                'subscription' => $subscription->refresh(),
                'admin' => $admin,
                'generated_password' => $generatedPassword,
            ];
        });
    }

    private function validateSubdomain(string $subdomain): void
    {
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $subdomain) !== 1) {
            throw ValidationException::withMessages([
                'subdomain' => 'El subdominio debe tener entre 3 y 50 caracteres (letras minúsculas, números y guiones internos).',
            ]);
        }

        /** @var array<int, string> $reserved */
        $reserved = array_map(
            static fn (string $item): string => Str::lower(trim($item)),
            (array) config('tenancy.reserved_subdomains', []),
        );

        if (in_array($subdomain, $reserved, true)) {
            throw ValidationException::withMessages([
                'subdomain' => sprintf('El subdominio "%s" está reservado por la plataforma.', $subdomain),
            ]);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
