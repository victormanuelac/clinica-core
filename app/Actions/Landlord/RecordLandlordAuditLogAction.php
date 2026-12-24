<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\LandlordAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

readonly class RecordLandlordAuditLogAction
{
    /**
     * Registra un evento inmutable en la bitácora del Landlord (estrictamente sin PHI).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        LandlordAuditAction $action,
        Model|string $auditable,
        ?User $actor = null,
        ?int $targetTenantId = null,
        array $metadata = [],
        string $source = 'user',
        ?string $auditableId = null,
    ): LandlordAuditLog {
        $auditableType = $auditable instanceof Model ? $auditable::class : $auditable;
        $resolvedId = $auditable instanceof Model ? (string) $auditable->getKey() : ($auditableId ?? '0');

        $request = app()->bound('request') ? request() : null;

        return LandlordAuditLog::query()->create([
            'actor_user_id' => $actor?->id,
            'target_tenant_id' => $targetTenantId,
            'source' => $source,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $resolvedId,
            'metadata' => $metadata,
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) ($request->userAgent() ?? ''), 0, 255) : null,
            'occurred_at' => now()->utc(),
        ]);
    }
}
