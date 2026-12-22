<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ValidationSeverity;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $rips_transmission_id
 * @property string $rule_code
 * @property ValidationSeverity $severity
 * @property string $field_path
 * @property string $muv_message
 * @property string $friendly_hint
 * @property bool $is_resolved
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'rips_transmission_id',
    'rule_code',
    'severity',
    'field_path',
    'muv_message',
    'friendly_hint',
    'is_resolved',
])]
class RipsValidationError extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => ValidationSeverity::class,
            'is_resolved' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<RipsTransmission, $this>
     */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(RipsTransmission::class, 'rips_transmission_id');
    }
}
