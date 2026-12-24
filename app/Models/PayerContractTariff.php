<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarifario contractual por código CUPS (SOAT, ISS, Convenio EPS o Particular).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $payer_contract_id
 * @property string $cups_code
 * @property string $tariff_scheme
 * @property string $unit_value
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'payer_contract_id',
    'cups_code',
    'tariff_scheme',
    'unit_value',
    'is_active',
])]
class PayerContractTariff extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PayerContract, $this>
     */
    public function payerContract(): BelongsTo
    {
        return $this->belongsTo(PayerContract::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
