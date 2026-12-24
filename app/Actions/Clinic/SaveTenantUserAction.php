<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

readonly class SaveTenantUserAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private TenantQuotaService $quotaService,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     email: string,
     *     password?: string|null,
     *     roles: array<int, string>,
     *     is_active?: bool,
     * }  $data
     */
    public function handle(array $data, User $actor, ?User $existing = null): User
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            throw new RuntimeException('No hay clínica activa en contexto para gestionar usuarios.');
        }

        $name = trim($data['name']);
        $email = mb_strtolower(trim($data['email']));
        $isActive = (bool) ($data['is_active'] ?? true);

        $roleValues = array_values(array_unique(array_map(
            static fn (string $role): string => ClinicRole::from($role)->value,
            $data['roles'],
        )));

        if ($roleValues === []) {
            throw ValidationException::withMessages([
                'roles' => 'Debes asignar al menos un rol al usuario dentro de esta clínica.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $existing, $tenant, $name, $email, $isActive, $roleValues): User {
            if ($existing instanceof User) {
                $belongsToTenant = $existing->tenants()
                    ->where('tenants.id', $tenant->id)
                    ->exists();

                if (! $belongsToTenant) {
                    throw ValidationException::withMessages([
                        'email' => 'El usuario no pertenece a la clínica activa.',
                    ]);
                }

                if ($existing->id === $actor->id && ! $isActive) {
                    throw ValidationException::withMessages([
                        'is_active' => 'No puedes desactivar tu propio acceso a la clínica.',
                    ]);
                }

                if ($existing->id === $actor->id && ! in_array(ClinicRole::AdminIps->value, $roleValues, true)) {
                    throw ValidationException::withMessages([
                        'roles' => 'No puedes retirar tu propio rol de Administrador de IPS.',
                    ]);
                }

                $duplicateEmail = User::query()
                    ->where('email', $email)
                    ->where('id', '!=', $existing->id)
                    ->exists();

                if ($duplicateEmail) {
                    throw ValidationException::withMessages([
                        'email' => 'Ya existe otra cuenta registrada con ese correo electrónico.',
                    ]);
                }

                $belongsElsewhere = $existing->tenants()
                    ->where('tenants.id', '!=', $tenant->id)
                    ->exists();

                if (! $belongsElsewhere) {
                    $updatePayload = [
                        'name' => $name,
                        'email' => $email,
                    ];

                    $rawPassword = (string) ($data['password'] ?? '');

                    if ($rawPassword !== '') {
                        $updatePayload['password'] = Hash::make($rawPassword);
                    }

                    $existing->update($updatePayload);
                }

                $wasActiveInTenant = (bool) DB::table('tenant_user')
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $existing->id)
                    ->value('is_active');

                if (! $wasActiveInTenant && $isActive) {
                    $this->quotaService->assertCanAddUser($tenant);
                }

                $existing->tenants()->updateExistingPivot($tenant->id, [
                    'is_active' => $isActive,
                ]);

                $user = $existing;
                $action = AuditAction::Update;
            } else {
                if ($isActive) {
                    $this->quotaService->assertCanAddUser($tenant);
                }

                $duplicateEmail = User::query()->where('email', $email)->exists();

                if ($duplicateEmail) {
                    throw ValidationException::withMessages([
                        'email' => 'Ya existe una cuenta registrada con ese correo electrónico.',
                    ]);
                }

                $rawPassword = (string) ($data['password'] ?? '');

                if ($rawPassword === '') {
                    throw ValidationException::withMessages([
                        'password' => 'La contraseña es obligatoria para crear un nuevo usuario.',
                    ]);
                }

                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($rawPassword),
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                $user->tenants()->attach($tenant->id, [
                    'is_active' => $isActive,
                ]);

                $action = AuditAction::Create;
            }

            app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $previousRoles = $user->getRoleNames()->sort()->values()->all();
            $sortedNewRoles = $roleValues;
            sort($sortedNewRoles);

            $user->syncRoles($roleValues);

            $this->auditLog->handle(
                action: $action,
                auditable: $user,
                actor: $actor,
                metadata: [
                    'target_user_id' => $user->id,
                    'roles' => implode(',', $roleValues),
                    'is_active' => $isActive,
                ],
                tenantId: $tenant->id,
            );

            if ($previousRoles !== $sortedNewRoles) {
                $this->auditLog->handle(
                    action: AuditAction::PermissionChange,
                    auditable: $user,
                    actor: $actor,
                    metadata: [
                        'target_user_id' => $user->id,
                        'previous_roles' => implode(',', $previousRoles),
                        'new_roles' => implode(',', $sortedNewRoles),
                    ],
                    tenantId: $tenant->id,
                );
            }

            return $user->fresh(['roles']) ?? $user;
        });
    }
}
