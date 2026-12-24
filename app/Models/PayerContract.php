<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentModality;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PayerContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $payer_nit
 * @property string $payer_name
 * @property string|null $payer_code_eps
 * @property string $cucon_code
 * @property PaymentModality $payment_modality
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property bool $is_active
 * @property string|null $fluvia_third_party_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'payer_nit',
    'payer_name',
    'payer_code_eps',
    'cucon_code',
    'payment_modality',
    'valid_from',
    'valid_until',
    'is_active',
    'fluvia_third_party_id',
])]
class PayerContract extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<PayerContractFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_modality' => PaymentModality::class,
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PayerContractTariff, $this>
     */
    public function tariffs(): HasMany
    {
        return $this->hasMany(PayerContractTariff::class);
    }

    public function isValidOn(?CarbonInterface $date = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $target = ($date ?? now(config('clinica.display_timezone', 'America/Bogota')))->toDateString();

        if ($this->valid_from->toDateString() > $target) {
            return false;
        }

        if ($this->valid_until !== null && $this->valid_until->toDateString() < $target) {
            return false;
        }

        return true;
    }

    /**
     * @param  Builder<PayerContract>  $query
     * @return Builder<PayerContract>
     */
    #[Scope]
    protected function activeOn(Builder $query, ?CarbonInterface $date = null): Builder
    {
        $target = ($date ?? now(config('clinica.display_timezone', 'America/Bogota')))->toDateString();

        return $query
            ->where('is_active', true)
            ->whereDate('valid_from', '<=', $target)
            ->where(function (Builder $sub) use ($target): void {
                $sub->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', $target);
            });
    }
}
