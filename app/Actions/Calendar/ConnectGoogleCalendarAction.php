<?php

declare(strict_types=1);

namespace App\Actions\Calendar;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\CalendarSync;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class ConnectGoogleCalendarAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_in: int,
     *     email: string|null,
     * }  $tokenData
     */
    public function handle(Professional $professional, array $tokenData, User $actor): CalendarSync
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $professional->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para conectar Google Calendar.');
        }

        return DB::transaction(function () use ($professional, $tokenData, $actor, $tenantId): CalendarSync {
            $existing = CalendarSync::query()
                ->where('professional_id', $professional->id)
                ->lockForUpdate()
                ->first();

            $existingRefreshToken = $existing instanceof CalendarSync ? $existing->refresh_token_encrypted : null;
            $existingEmail = $existing instanceof CalendarSync ? $existing->google_account_email : null;
            $refreshToken = $tokenData['refresh_token'] ?? $existingRefreshToken;
            $accountEmail = $tokenData['email'] ?? $existingEmail ?? $actor->email;

            $sync = CalendarSync::query()->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'professional_id' => $professional->id,
                ],
                [
                    'provider' => 'google_calendar',
                    'google_account_email' => $accountEmail,
                    'calendar_id' => 'primary',
                    'access_token_encrypted' => $tokenData['access_token'],
                    'refresh_token_encrypted' => $refreshToken,
                    'token_expires_at' => now()->addSeconds(max(60, $tokenData['expires_in'])),
                    'sync_enabled' => true,
                    'hide_patient_pii' => true,
                ],
            );

            $this->auditLog->handle(
                action: $existing instanceof CalendarSync ? AuditAction::Update : AuditAction::Create,
                auditable: $sync,
                actor: $actor,
                metadata: [
                    'professional_id' => $professional->id,
                    'provider' => 'google_calendar',
                    'hide_patient_pii' => true,
                ],
                tenantId: $tenantId,
            );

            return $sync;
        });
    }
}
