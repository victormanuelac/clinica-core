<?php

declare(strict_types=1);

namespace App\Actions\Calendar;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\CalendarSync;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class DisconnectGoogleCalendarAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(CalendarSync $sync, User $actor): CalendarSync
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $sync->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para desconectar Google Calendar.');
        }

        return DB::transaction(function () use ($sync, $actor, $tenantId): CalendarSync {
            $locked = CalendarSync::query()->lockForUpdate()->findOrFail($sync->id);

            $locked->update([
                'access_token_encrypted' => null,
                'refresh_token_encrypted' => null,
                'token_expires_at' => null,
                'sync_enabled' => false,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'professional_id' => $locked->professional_id,
                    'disconnected' => true,
                ],
                tenantId: $tenantId,
            );

            return $locked;
        });
    }
}
