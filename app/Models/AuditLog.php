<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditAction;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property AuditAction $action
 * @property string $auditable_type
 * @property string $auditable_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'tenant_id',
    'user_id',
    'action',
    'auditable_type',
    'auditable_id',
    'ip_address',
    'user_agent',
    'metadata',
    'created_at',
])]
class AuditLog extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (self $auditLog): void {
            if ($auditLog->getAttribute('created_at') === null) {
                $auditLog->setAttribute('created_at', now());
            }
        });

        static::updating(function (): never {
            throw new LogicException('Los registros de auditoría clínica son inmutables y no pueden modificarse.');
        });

        static::deleting(function (): never {
            throw new LogicException('Los registros de auditoría clínica son inmutables y no pueden eliminarse.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
