<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ErpConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $base_url
 * @property string $tenant_host
 * @property string|null $api_token_encrypted
 * @property string|null $webhook_secret_encrypted
 * @property bool $is_active
 * @property CarbonImmutable|null $last_verified_at
 * @property bool $cash_shift_open
 * @property string|null $last_low_stock_alert
 * @property CarbonImmutable|null $last_cash_alert_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'base_url',
    'tenant_host',
    'api_token_encrypted',
    'webhook_secret_encrypted',
    'is_active',
    'last_verified_at',
    'cash_shift_open',
    'last_low_stock_alert',
    'last_cash_alert_at',
])]
#[Hidden([
    'api_token_encrypted',
    'webhook_secret_encrypted',
])]
class ErpConnection extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ErpConnectionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_token_encrypted' => 'encrypted',
            'webhook_secret_encrypted' => 'encrypted',
            'is_active' => 'boolean',
            'last_verified_at' => 'immutable_datetime',
            'cash_shift_open' => 'boolean',
            'last_cash_alert_at' => 'immutable_datetime',
        ];
    }

    public function canDispatch(): bool
    {
        return $this->is_active && filled($this->api_token_encrypted) && $this->base_url !== '';
    }
}
