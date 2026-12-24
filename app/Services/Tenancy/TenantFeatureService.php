<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;

readonly class TenantFeatureService
{
    /**
     * Resuelve la matriz efectiva de módulos habilitados (plan + feature_overrides).
     *
     * @return array<string, bool>
     */
    public function effectiveFeatures(Tenant $tenant): array
    {
        $subscription = $tenant->currentSubscription()->with('plan')->first();
        $plan = $subscription instanceof TenantSubscription ? $subscription->plan : null;
        $planFlags = $plan instanceof SaasPlan ? ($plan->feature_flags ?? []) : [];
        $overrides = $subscription instanceof TenantSubscription ? ($subscription->feature_overrides ?? []) : [];

        $resolved = [];

        foreach (array_keys(SaasPlan::availableFeatures()) as $key) {
            if (array_key_exists($key, $overrides)) {
                $resolved[$key] = (bool) $overrides[$key];
            } elseif ($plan instanceof SaasPlan) {
                $resolved[$key] = (bool) ($planFlags[$key] ?? false);
            } else {
                // Compatibilidad hacia atrás para tenants legacy sin suscripción asignada
                $resolved[$key] = true;
            }
        }

        return $resolved;
    }

    public function hasFeature(Tenant $tenant, string $feature): bool
    {
        $features = $this->effectiveFeatures($tenant);

        return (bool) ($features[$feature] ?? false);
    }
}
