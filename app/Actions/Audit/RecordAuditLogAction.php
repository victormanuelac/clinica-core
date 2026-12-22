<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

readonly class RecordAuditLogAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private ?Request $request = null,
    ) {}

    /**
     * Registra un evento inmutable de auditoría sin incluir datos sensibles PHI/PII.
     *
     * @param  array<string, scalar|null>  $metadata
     */
    public function handle(
        AuditAction $action,
        Model|string $auditable,
        int|string $auditableId = '',
        ?User $actor = null,
        array $metadata = [],
        ?int $tenantId = null,
    ): AuditLog {
        $resolvedTenantId = $tenantId ?? $this->tenantContext->id();

        if ($resolvedTenantId === null) {
            throw new InvalidArgumentException('Se requiere un tenant activo para registrar un evento de auditoría.');
        }

        $auditableType = $auditable instanceof Model ? $auditable->getMorphClass() : $auditable;
        $resolvedAuditableId = $auditable instanceof Model
            ? (string) $auditable->getKey()
            : (string) $auditableId;

        $resolvedUserId = $actor?->id;

        if ($resolvedUserId === null && $this->request?->user() instanceof User) {
            $resolvedUserId = $this->request->user()->id;
        }

        return AuditLog::query()->create([
            'tenant_id' => $resolvedTenantId,
            'user_id' => $resolvedUserId,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $resolvedAuditableId,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request?->userAgent(),
            'metadata' => $metadata !== [] ? $metadata : null,
        ]);
    }
}
