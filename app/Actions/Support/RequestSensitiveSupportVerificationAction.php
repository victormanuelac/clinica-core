<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\ClinicRole;
use App\Enums\LandlordAuditAction;
use App\Enums\SensitiveSupportActionType;
use App\Models\SupportSensitiveVerification;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SensitiveSupportVerificationNotification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class RequestSensitiveSupportVerificationAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    public function handle(
        SupportTicket $ticket,
        User $actor,
        SensitiveSupportActionType $actionType,
        string $summary,
    ): SupportSensitiveVerification {
        $tenant = Tenant::query()->findOrFail($ticket->tenant_id);
        $admin = $this->findAdminIps($tenant);

        if (! $admin instanceof User) {
            throw ValidationException::withMessages([
                'sensitiveAction' => 'La clínica no tiene un Administrador IPS activo con correo registrado para confirmar.',
            ]);
        }

        $plainToken = Str::random(48);
        $verification = SupportSensitiveVerification::withoutGlobalScopes()->create([
            'support_ticket_id' => $ticket->id,
            'tenant_id' => $tenant->id,
            'requested_by_user_id' => $actor->id,
            'action_type' => $actionType,
            'summary' => Str::limit(trim($summary), 240, ''),
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->utc()->addMinutes(30),
        ]);

        $baseDomain = (string) config('tenancy.base_domain', 'localhost');
        $scheme = str_starts_with((string) config('app.url', 'http://localhost'), 'https://') ? 'https' : 'http';
        $verifyUrl = sprintf(
            '%s://%s.%s/soporte/verificar-solicitud/%s',
            $scheme,
            $tenant->subdomain,
            $baseDomain,
            $plainToken,
        );

        $admin->notify(new SensitiveSupportVerificationNotification(
            ticketNumber: $ticket->ticket_number,
            actionLabel: $actionType->label(),
            summary: $verification->summary,
            verifyUrl: $verifyUrl,
        ));

        $this->landlordAuditLog->handle(
            action: LandlordAuditAction::SensitiveRequestCreate,
            auditable: $verification,
            actor: $actor,
            targetTenantId: $tenant->id,
            metadata: [
                'ticket_number' => $ticket->ticket_number,
                'action_type' => $actionType->value,
            ],
        );

        return $verification;
    }

    private function findAdminIps(Tenant $tenant): ?User
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);

        try {
            $users = $tenant->users()->wherePivot('is_active', true)->get();

            foreach ($users as $user) {
                if ($user->hasRole(ClinicRole::AdminIps->value)) {
                    return $user;
                }
            }

            return null;
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }
}
