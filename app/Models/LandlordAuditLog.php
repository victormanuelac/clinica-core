<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LandlordAuditAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Bitácora estrictamente inmutable del operador Landlord (Cero PHI).
 *
 * @property int $id
 * @property int|null $actor_user_id
 * @property int|null $target_tenant_id
 * @property string $source
 * @property LandlordAuditAction $action
 * @property string $auditable_type
 * @property string $auditable_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable $occurred_at
 */
#[Fillable([
    'actor_user_id',
    'target_tenant_id',
    'source',
    'action',
    'auditable_type',
    'auditable_id',
    'metadata',
    'ip_address',
    'user_agent',
    'occurred_at',
])]
class LandlordAuditLog extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => LandlordAuditAction::class,
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Los registros de auditoría del Landlord son inmutables y no pueden modificarse.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Los registros de auditoría del Landlord son inmutables y no pueden eliminarse.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function targetTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'target_tenant_id');
    }
}
