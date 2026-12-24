<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Conexión cifrada de la cuenta Fluvia ERP del Operador SaaS (desacoplada del Fluvia clínico de cada IPS).
 *
 * @property int $id
 * @property string $provider
 * @property string $base_url
 * @property string $tenant_host
 * @property string|null $api_token_encrypted
 * @property string|null $webhook_secret_encrypted
 * @property int $emit_days_before_cutoff
 * @property int $default_payment_days
 * @property bool $is_active
 * @property CarbonImmutable|null $last_verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'provider',
    'base_url',
    'tenant_host',
    'api_token_encrypted',
    'webhook_secret_encrypted',
    'emit_days_before_cutoff',
    'default_payment_days',
    'is_active',
    'last_verified_at',
])]
#[Hidden([
    'api_token_encrypted',
    'webhook_secret_encrypted',
])]
class LandlordBillingConnection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_token_encrypted' => 'encrypted',
            'webhook_secret_encrypted' => 'encrypted',
            'emit_days_before_cutoff' => 'integer',
            'default_payment_days' => 'integer',
            'is_active' => 'boolean',
            'last_verified_at' => 'immutable_datetime',
        ];
    }

    public static function activeFluvia(): ?self
    {
        return self::query()
            ->where('provider', 'fluvia_saas')
            ->first();
    }

    public function canDispatch(): bool
    {
        return $this->is_active && filled($this->api_token_encrypted) && trim($this->base_url) !== '';
    }
}
