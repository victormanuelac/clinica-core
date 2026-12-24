<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\SubscriptionStatus;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantSubscription>
 */
class TenantSubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now()->utc();

        return [
            'tenant_id' => Tenant::factory(),
            'saas_plan_id' => SaasPlan::factory(),
            'pending_plan_id' => null,
            'billing_cycle' => BillingCycle::Monthly,
            'pending_billing_cycle' => null,
            'billing_mode' => BillingMode::FluviaAuto,
            'status' => SubscriptionStatus::Active,
            'price_agreed_cop' => '490000.00',
            'grace_days_override' => null,
            'quota_overrides' => null,
            'feature_overrides' => null,
            'auto_suspend' => true,
            'fluvia_customer_id' => null,
            'starts_at' => $now,
            'trial_ends_at' => null,
            'current_period_start' => $now,
            'current_period_end' => $now->addMonth(),
            'next_billing_at' => $now->addMonth(),
            'grace_ends_at' => null,
            'cancelled_at' => null,
        ];
    }
}
