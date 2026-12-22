<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\CalendarSyncFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $professional_id
 * @property string $provider
 * @property string|null $google_account_email
 * @property string $calendar_id
 * @property string|null $access_token_encrypted
 * @property string|null $refresh_token_encrypted
 * @property CarbonImmutable|null $token_expires_at
 * @property bool $sync_enabled
 * @property bool $hide_patient_pii
 * @property CarbonImmutable|null $last_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'professional_id',
    'provider',
    'google_account_email',
    'calendar_id',
    'access_token_encrypted',
    'refresh_token_encrypted',
    'token_expires_at',
    'sync_enabled',
    'hide_patient_pii',
    'last_synced_at',
])]
#[Hidden([
    'access_token_encrypted',
    'refresh_token_encrypted',
])]
class CalendarSync extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<CalendarSyncFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token_encrypted' => 'encrypted',
            'refresh_token_encrypted' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
            'sync_enabled' => 'boolean',
            'hide_patient_pii' => 'boolean',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Professional, $this>
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function canSync(): bool
    {
        return $this->sync_enabled && filled($this->refresh_token_encrypted ?: $this->access_token_encrypted);
    }
}
