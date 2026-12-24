<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TenantSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Suscripción SaaS de una clínica (snapshot de precio, ciclo, overrides y estado de cobro).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $saas_plan_id
 * @property int|null $pending_plan_id
 * @property BillingCycle $billing_cycle
 * @property BillingCycle|null $pending_billing_cycle
 * @property BillingMode $billing_mode
 * @property SubscriptionStatus $status
 * @property string $price_agreed_cop
 * @property int|null $grace_days_override
 * @property array<string, int|null>|null $quota_overrides
 * @property array<string, bool>|null $feature_overrides
 * @property bool $auto_suspend
 * @property string|null $fluvia_customer_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $current_period_start
 * @property CarbonImmutable|null $current_period_end
 * @property CarbonImmutable|null $next_billing_at
 * @property CarbonImmutable|null $grace_ends_at
 * @property CarbonImmutable|null $cancelled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'saas_plan_id',
    'pending_plan_id',
    'billing_cycle',
    'pending_billing_cycle',
    'billing_mode',
    'status',
    'price_agreed_cop',
    'grace_days_override',
    'quota_overrides',
    'feature_overrides',
    'auto_suspend',
    'fluvia_customer_id',
    'starts_at',
    'trial_ends_at',
    'current_period_start',
    'current_period_end',
    'next_billing_at',
    'grace_ends_at',
    'cancelled_at',
])]
class TenantSubscription extends Model
{
    /** @use HasFactory<TenantSubscriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'pending_billing_cycle' => BillingCycle::class,
            'billing_mode' => BillingMode::class,
            'status' => SubscriptionStatus::class,
            'price_agreed_cop' => 'decimal:2',
            'grace_days_override' => 'integer',
            'quota_overrides' => 'array',
            'feature_overrides' => 'array',
            'auto_suspend' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'current_period_start' => 'immutable_datetime',
            'current_period_end' => 'immutable_datetime',
            'next_billing_at' => 'immutable_datetime',
            'grace_ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<SaasPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    /**
     * @return BelongsTo<SaasPlan, $this>
     */
    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'pending_plan_id');
    }

    /**
     * @return HasMany<SaasInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(SaasInvoice::class, 'tenant_subscription_id')->latest('id');
    }

    public function effectiveGraceDays(): int
    {
        if ($this->grace_days_override !== null) {
            return $this->grace_days_override;
        }

        return $this->plan->grace_days ?? 7;
    }

    public function monthlyEquivalentCop(): float
    {
        $agreed = (float) $this->price_agreed_cop;

        return match ($this->billing_cycle) {
            BillingCycle::Quarterly => $agreed / 3.0,
            BillingCycle::Yearly => $agreed / 12.0,
            BillingCycle::Monthly, BillingCycle::Custom => $agreed,
        };
    }
}
