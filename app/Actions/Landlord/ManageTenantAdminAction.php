<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\ClinicRole;
use App\Enums\LandlordAuditAction;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class ManageTenantAdminAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Agrega o vincula un usuario como AdminIps dentro del tenant.
     *
     * @return array{user: User, generated_password: string|null}
     */
    public function provisionAdmin(Tenant $tenant, string $name, string $email, User $actor): array
    {
        $cleanEmail = Str::lower(trim($email));
        $cleanName = trim($name);

        if ($cleanEmail === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'admin_email' => 'Debe indicar un correo electrónico válido para el Administrador IPS.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $cleanName, $cleanEmail, $actor): array {
            $generatedPassword = null;
            $user = User::query()->where('email', $cleanEmail)->first();

            if (! $user instanceof User) {
                $generatedPassword = Str::password(24);
                $user = User::query()->create([
                    'name' => $cleanName !== '' ? $cleanName : 'Administrador IPS',
                    'email' => $cleanEmail,
                    'password' => Hash::make($generatedPassword),
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $tenant->users()->syncWithoutDetaching([
                $user->id => ['is_active' => true],
            ]);

            $tenant->users()->updateExistingPivot($user->id, ['is_active' => true]);

            (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

            $this->tenantContext->runForTenant($tenant, function () use ($user): void {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                if (! $user->hasRole(ClinicRole::AdminIps->value)) {
                    $user->assignRole(ClinicRole::AdminIps->value);
                }
            });

            $this->auditLog->handle(
                action: LandlordAuditAction::AdminProvision,
                auditable: $user,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'admin_user_id' => $user->id,
                    'created_new_account' => $generatedPassword !== null,
                ],
            );

            return [
                'user' => $user,
                'generated_password' => $generatedPassword,
            ];
        });
    }

    /**
     * Regenera una contraseña aleatoria de 24 caracteres mostrada una única vez.
     */
    public function resetPassword(Tenant $tenant, User $targetAdmin, User $actor): string
    {
        if (! $tenant->users()->where('users.id', $targetAdmin->id)->exists()) {
            throw ValidationException::withMessages([
                'admin' => 'El usuario indicado no pertenece a esta clínica.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $targetAdmin, $actor): string {
            $newPassword = Str::password(24);
            $targetAdmin->update([
                'password' => Hash::make($newPassword),
            ]);

            $this->auditLog->handle(
                action: LandlordAuditAction::AdminPasswordReset,
                auditable: $targetAdmin,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'admin_user_id' => $targetAdmin->id,
                ],
            );

            return $newPassword;
        });
    }

    /**
     * Activa o desactiva la membresía del usuario en esta clínica (sin afectar otras clínicas).
     */
    public function toggleMembership(Tenant $tenant, User $targetAdmin, User $actor): bool
    {
        $membership = $tenant->users()->where('users.id', $targetAdmin->id)->first();

        if (! $membership instanceof User) {
            throw ValidationException::withMessages([
                'admin' => 'El usuario indicado no pertenece a esta clínica.',
            ]);
        }

        /** @var object{is_active?: bool|int}|null $pivot */
        $pivot = $membership->getAttribute('pivot');
        $currentlyActive = $pivot !== null && (bool) ($pivot->is_active ?? false);
        $nextActive = ! $currentlyActive;

        return DB::transaction(function () use ($tenant, $targetAdmin, $actor, $nextActive): bool {
            $tenant->users()->updateExistingPivot($targetAdmin->id, ['is_active' => $nextActive]);

            $this->auditLog->handle(
                action: LandlordAuditAction::AdminMembershipToggle,
                auditable: $targetAdmin,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'admin_user_id' => $targetAdmin->id,
                    'is_active' => $nextActive,
                ],
            );

            return $nextActive;
        });
    }
}
