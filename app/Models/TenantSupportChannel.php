<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupportChannelType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Configuración de canales externos de aviso de soporte decidida por el AdminIps de cada clínica.
 * Jamás transmite PHI ni el cuerpo del ticket.
 *
 * @property int $id
 * @property int $tenant_id
 * @property SupportChannelType $channel
 * @property bool $is_enabled
 * @property string|null $destination
 * @property array<string, mixed>|null $credentials_encrypted
 * @property bool $notify_on_reply
 * @property bool $notify_on_status_change
 * @property bool $notify_on_incident
 * @property CarbonImmutable|null $last_tested_at
 * @property CarbonImmutable|null $last_dispatched_at
 * @property string|null $last_error
 * @property int|null $updated_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'channel',
    'is_enabled',
    'destination',
    'credentials_encrypted',
    'notify_on_reply',
    'notify_on_status_change',
    'notify_on_incident',
    'last_tested_at',
    'last_dispatched_at',
    'last_error',
    'updated_by_user_id',
])]
#[Hidden([
    'credentials_encrypted',
])]
class TenantSupportChannel extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => SupportChannelType::class,
            'is_enabled' => 'boolean',
            'credentials_encrypted' => 'encrypted:array',
            'notify_on_reply' => 'boolean',
            'notify_on_status_change' => 'boolean',
            'notify_on_incident' => 'boolean',
            'last_tested_at' => 'immutable_datetime',
            'last_dispatched_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function hasCredentials(): bool
    {
        $creds = $this->credentials_encrypted;

        if (! is_array($creds) || trim((string) $this->destination) === '') {
            return false;
        }

        return match ($this->channel) {
            SupportChannelType::Telegram => filled($creds['bot_token'] ?? null),
            SupportChannelType::WhatsApp => filled($creds['access_token'] ?? null) && filled($creds['phone_number_id'] ?? null),
        };
    }
}
