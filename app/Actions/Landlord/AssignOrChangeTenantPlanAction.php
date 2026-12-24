<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\LandlordAuditAction;
use App\Enums\SubscriptionStatus;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class AssignOrChangeTenantPlanAction
{
    public function __construct(
        private TenantQuotaService $quotaService,
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Asigna o cambia el plan SaaS de un tenant (upgrade inmediato o downgrade programado al corte + overrides).
     *
     * @param  array{
     *     saas_plan_id: int,
     *     billing_cycle: string|BillingCycle,
     *     billing_mode: string|BillingMode,
     *     apply_timing?: string,
     *     price_agreed_cop?: string|int|float|null,
     *     grace_days_override?: int|string|null,
     *     auto_suspend?: bool,
     *     quota_overrides?: array<string, int|string|null>|null,
     *     feature_overrides?: array<string, bool>|null,
     * }  $data
     */
    public function handle(Tenant $tenant, array $data, User $actor): TenantSubscription
    {
        $targetPlan = SaasPlan::query()->find($data['saas_plan_id']);

        if (! $targetPlan instanceof SaasPlan || ! $targetPlan->is_active) {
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

        $applyTiming = (string) ($data['apply_timing'] ?? 'immediate');

        return DB::transaction(function () use ($tenant, $targetPlan, $cycle, $mode, $applyTiming, $data, $actor): TenantSubscription {
            $current = $tenant->currentSubscription()->lockForUpdate()->first();
            $normalizedQuotas = $this->normalizeQuotaOverrides($data['quota_overrides'] ?? null);
            $normalizedFeatures = $this->normalizeFeatureOverrides($data['feature_overrides'] ?? null);
            $rawGrace = $data['grace_days_override'] ?? null;
            $graceOverride = $rawGrace !== null && $rawGrace !== '' ? max(0, (int) $rawGrace) : null;

            if (! $current instanceof TenantSubscription) {
                $now = now()->utc();
                $agreedPrice = isset($data['price_agreed_cop']) && $data['price_agreed_cop'] !== ''
                    ? number_format(max(0.0, (float) $data['price_agreed_cop']), 2, '.', '')
                    : ($mode === BillingMode::ManualCourtesy ? '0.00' : $targetPlan->priceForCycle($cycle));

                $subscription = TenantSubscription::query()->create([
                    'tenant_id' => $tenant->id,
                    'saas_plan_id' => $targetPlan->id,
                    'billing_cycle' => $cycle,
                    'billing_mode' => $mode,
                    'status' => SubscriptionStatus::Active,
                    'price_agreed_cop' => $agreedPrice,
                    'grace_days_override' => $graceOverride,
                    'quota_overrides' => $normalizedQuotas,
                    'feature_overrides' => $normalizedFeatures,
                    'auto_suspend' => (bool) ($data['auto_suspend'] ?? ($mode === BillingMode::FluviaAuto)),
                    'starts_at' => $now,
                    'current_period_start' => $now,
                    'current_period_end' => $now->addMonths($cycle->months()),
                    'next_billing_at' => $mode === BillingMode::FluviaAuto ? $now->addMonths($cycle->months()) : null,
                ]);

                $this->auditLog->handle(
                    action: LandlordAuditAction::SubscriptionAssign,
                    auditable: $subscription,
                    actor: $actor,
                    targetTenantId: $tenant->id,
                    metadata: [
                        'subdomain' => $tenant->subdomain,
                        'plan_code' => $targetPlan->code,
                        'billing_cycle' => $cycle->value,
                        'billing_mode' => $mode->value,
                        'price_agreed_cop' => $agreedPrice,
                    ],
                );

                return $subscription->refresh();
            }

            if ($applyTiming === 'next_cycle' && $current->saas_plan_id !== $targetPlan->id) {
                $conflicts = $this->quotaService->validateFitForPlan($tenant, $targetPlan);

                if ($conflicts !== []) {
                    throw ValidationException::withMessages([
                        'saas_plan_id' => implode(' ', $conflicts),
                    ]);
                }

                $current->update([
                    'pending_plan_id' => $targetPlan->id,
                    'pending_billing_cycle' => $cycle,
                ]);

                $this->auditLog->handle(
                    action: LandlordAuditAction::SubscriptionChange,
                    auditable: $current,
                    actor: $actor,
                    targetTenantId: $tenant->id,
                    metadata: [
                        'subdomain' => $tenant->subdomain,
                        'timing' => 'next_cycle',
                        'pending_plan_code' => $targetPlan->code,
                        'pending_cycle' => $cycle->value,
                    ],
                );

                return $current->refresh();
            }

            $agreedPrice = isset($data['price_agreed_cop']) && $data['price_agreed_cop'] !== ''
                ? number_format(max(0.0, (float) $data['price_agreed_cop']), 2, '.', '')
                : ($mode === BillingMode::ManualCourtesy ? '0.00' : $targetPlan->priceForCycle($cycle));

            $current->update([
                'saas_plan_id' => $targetPlan->id,
                'pending_plan_id' => null,
                'pending_billing_cycle' => null,
                'billing_cycle' => $cycle,
                'billing_mode' => $mode,
                'price_agreed_cop' => $agreedPrice,
                'grace_days_override' => $graceOverride,
                'quota_overrides' => $normalizedQuotas,
                'feature_overrides' => $normalizedFeatures,
                'auto_suspend' => (bool) ($data['auto_suspend'] ?? $current->auto_suspend),
                'next_billing_at' => $mode === BillingMode::FluviaAuto
                    ? ($current->current_period_end ?? now()->utc()->addMonths($cycle->months()))
                    : null,
            ]);

            $this->auditLog->handle(
                action: LandlordAuditAction::SubscriptionChange,
                auditable: $current,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'timing' => 'immediate',
                    'plan_code' => $targetPlan->code,
                    'billing_cycle' => $cycle->value,
                    'billing_mode' => $mode->value,
                    'price_agreed_cop' => $agreedPrice,
                ],
            );

            return $current->refresh();
        });
    }

    /**
     * @param  array<string, int|string|null>|null  $raw
     * @return array<string, int|null>|null
     */
    private function normalizeQuotaOverrides(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        $clean = [];

        foreach (['max_users', 'max_professionals', 'max_consulting_rooms'] as $key) {
            if (! array_key_exists($key, $raw)) {
                continue;
            }

            $val = $raw[$key];

            if ($val === '' || $val === null) {
                continue;
            }

            $intVal = (int) $val;

            if ($intVal > 0) {
                $clean[$key] = $intVal;
            }
        }

        return $clean !== [] ? $clean : null;
    }

    /**
     * @param  array<string, bool>|null  $raw
     * @return array<string, bool>|null
     */
    private function normalizeFeatureOverrides(?array $raw): ?array
    {
        if ($raw === null || $raw === []) {
            return null;
        }

        $validKeys = array_keys(SaasPlan::availableFeatures());
        $clean = [];

        foreach ($raw as $key => $enabled) {
            if (in_array($key, $validKeys, true)) {
                $clean[$key] = (bool) $enabled;
            }
        }

        return $clean !== [] ? $clean : null;
    }
}
