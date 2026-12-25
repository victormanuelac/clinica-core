<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ProfessionalContractType;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

readonly class SaveProfessionalAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private TenantQuotaService $quotaService,
    ) {}

    /**
     * @param  array{
     *     user_mode?: string,
     *     user_id?: int|string|null,
     *     name?: string,
     *     email?: string,
     *     password?: string|null,
     *     document_type?: string|null,
     *     document_number?: string|null,
     *     service_code?: string|null,
     *     rethus_number: string,
     *     specialty: string,
     *     contract_type: string|ProfessionalContractType,
     *     fee_percentage?: string|int|float|null,
     *     fixed_visit_fee?: string|int|float|null,
     *     is_active?: bool,
     *     consulting_room_ids?: array<int, int|string>,
     *     primary_consulting_room_id?: int|string|null,
     * }  $data
     */
    public function handle(array $data, User $actor, ?Professional $existing = null): Professional
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || ($existing instanceof Professional && $existing->tenant_id !== $tenant->id)) {
            throw new RuntimeException('No hay clínica activa para gestionar médicos.');
        }

        $contractType = $data['contract_type'] instanceof ProfessionalContractType
            ? $data['contract_type']
            : ProfessionalContractType::from($data['contract_type']);

        $rethus = trim($data['rethus_number']);
        $specialty = trim($data['specialty']);

        return DB::transaction(function () use ($data, $actor, $existing, $tenant, $contractType, $rethus, $specialty): Professional {
            $duplicateRethus = Professional::query()
                ->where('rethus_number', $rethus)
                ->when($existing instanceof Professional, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();

            if ($duplicateRethus) {
                throw ValidationException::withMessages([
                    'rethus_number' => 'Ya existe un profesional registrado con este número RETHUS en la clínica.',
                ]);
            }

            $targetActive = (bool) ($data['is_active'] ?? true);

            if ($targetActive && (! $existing instanceof Professional || ! $existing->is_active)) {
                $this->quotaService->assertCanAddProfessional($tenant);
            }

            if ($existing instanceof Professional) {
                $user = $existing->user;

                if (! $user instanceof User) {
                    throw new RuntimeException('El usuario vinculado al profesional no existe.');
                }

                $newName = trim((string) ($data['name'] ?? ''));
                $belongsElsewhere = $user->tenants()
                    ->where('tenants.id', '!=', $tenant->id)
                    ->exists();

                if (! $belongsElsewhere && $newName !== '' && $newName !== $user->name) {
                    $user->update(['name' => $newName]);
                }
            } else {
                $user = $this->resolveUserForCreation($data, $tenant->id);
            }

            $roleChanged = $this->syncClinicalRole($user, $contractType, $tenant->id);

            $rawFeePct = $data['fee_percentage'] ?? null;
            $feePct = $rawFeePct !== null && $rawFeePct !== ''
                ? number_format((float) $rawFeePct, 2, '.', '')
                : null;
            $rawFixedFee = $data['fixed_visit_fee'] ?? null;
            $fixedFee = $rawFixedFee !== null && $rawFixedFee !== ''
                ? number_format((float) $rawFixedFee, 2, '.', '')
                : null;

            $payload = [
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'rethus_number' => $rethus,
                'specialty' => $specialty,
                'contract_type' => $contractType,
                'fee_percentage' => $feePct,
                'fixed_visit_fee' => $fixedFee,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            // Identificación y servicio habilitado: los exige el RIPS (C20, C21 y C08).
            foreach (['document_type', 'document_number', 'service_code'] as $field) {
                if (array_key_exists($field, $data)) {
                    $value = strtoupper(trim((string) $data[$field]));
                    $payload[$field] = $value !== '' ? $value : null;
                }
            }

            $targetActive = (bool) ($data['is_active'] ?? true);

            if ($targetActive && (! $existing instanceof Professional || ! $existing->is_active)) {
                $this->quotaService->assertCanAddProfessional($tenant);
            }

            if ($existing instanceof Professional) {
                $existing->update($payload);
                $professional = $existing;
                $action = AuditAction::Update;
            } else {
                $professional = Professional::query()->create($payload);
                $action = AuditAction::Create;
            }

            if (array_key_exists('consulting_room_ids', $data)) {
                $rawRoomIds = array_map('intval', $data['consulting_room_ids']);
                $rawPrimaryRoom = $data['primary_consulting_room_id'] ?? null;
                $primaryRoomId = $rawPrimaryRoom !== null && $rawPrimaryRoom !== ''
                    ? (int) $rawPrimaryRoom
                    : null;

                if ($primaryRoomId !== null && ! in_array($primaryRoomId, $rawRoomIds, true)) {
                    $rawRoomIds[] = $primaryRoomId;
                }

                $validRoomIds = ConsultingRoom::query()
                    ->whereIn('id', array_values(array_unique($rawRoomIds)))
                    ->pluck('id')
                    ->all();

                $syncPayload = [];

                foreach ($validRoomIds as $roomId) {
                    $syncPayload[$roomId] = [
                        'tenant_id' => $tenant->id,
                        'is_primary' => $primaryRoomId === $roomId,
                    ];
                }

                $professional->consultingRooms()->sync($syncPayload);
            }

            $this->auditLog->handle(
                action: $action,
                auditable: $professional,
                actor: $actor,
                metadata: [
                    'professional_id' => $professional->id,
                    'contract_type' => $contractType->value,
                    'is_active' => $professional->is_active,
                ],
                tenantId: $tenant->id,
            );

            if ($roleChanged) {
                $this->auditLog->handle(
                    action: AuditAction::PermissionChange,
                    auditable: $user,
                    actor: $actor,
                    metadata: [
                        'target_user_id' => $user->id,
                        'professional_id' => $professional->id,
                        'clinical_role' => $contractType->isVisiting()
                            ? ClinicRole::EspecialistaVisitante->value
                            : ClinicRole::Medico->value,
                    ],
                    tenantId: $tenant->id,
                );
            }

            return $professional->fresh(['user', 'consultingRooms']) ?? $professional;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUserForCreation(array $data, int $tenantId): User
    {
        $mode = (string) ($data['user_mode'] ?? 'new');

        if ($mode === 'existing') {
            $userId = (int) ($data['user_id'] ?? 0);
            $user = User::query()
                ->whereHas('tenants', static fn ($q) => $q->where('tenants.id', $tenantId)->where('tenant_user.is_active', true))
                ->find($userId);

            if (! $user instanceof User) {
                throw ValidationException::withMessages([
                    'user_id' => 'El usuario seleccionado no pertenece activamente a esta clínica.',
                ]);
            }

            $alreadyProfessional = Professional::query()->where('user_id', $user->id)->exists();

            if ($alreadyProfessional) {
                throw ValidationException::withMessages([
                    'user_id' => 'Este usuario ya tiene un perfil de médico creado en la clínica.',
                ]);
            }

            return $user;
        }

        if ($mode === 'existing_email') {
            $email = mb_strtolower(trim((string) ($data['email'] ?? '')));

            if ($email === '') {
                throw ValidationException::withMessages([
                    'email' => 'Ingrese el correo del especialista visitante existente para vincularlo a esta clínica.',
                ]);
            }

            $user = User::query()->where('email', $email)->first();

            $isEligibleVisitingSpecialist = $user instanceof User
                && ! $user->isLandlord()
                && Professional::withoutGlobalScopes()
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->where('contract_type', ProfessionalContractType::VisitingSpecialist->value)
                    ->exists();

            if (! $user instanceof User || ! $isEligibleVisitingSpecialist) {
                throw ValidationException::withMessages([
                    'email' => 'No es posible vincular esa cuenta: verifique que corresponda a un especialista visitante activo habilitado en la plataforma.',
                ]);
            }

            $alreadyProfessional = Professional::query()->where('user_id', $user->id)->exists();

            if ($alreadyProfessional) {
                throw ValidationException::withMessages([
                    'email' => 'No es posible vincular esa cuenta: verifique que corresponda a un especialista visitante activo habilitado en la plataforma.',
                ]);
            }

            $user->tenants()->syncWithoutDetaching([$tenantId => ['is_active' => true]]);

            return $user;
        }

        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $name === '' || $password === '') {
            throw ValidationException::withMessages([
                'email' => 'Nombre, correo y contraseña son obligatorios para crear el acceso del médico.',
            ]);
        }

        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser instanceof User) {
            throw ValidationException::withMessages([
                'email' => 'Ya existe una cuenta con ese correo; usa la opción de vincular usuario existente si pertenece a esta clínica.',
            ]);
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ]);

        $user->tenants()->attach($tenantId, ['is_active' => true]);

        return $user;
    }

    private function syncClinicalRole(User $user, ProfessionalContractType $contractType, int $tenantId): bool
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);

        $targetRole = $contractType->isVisiting()
            ? ClinicRole::EspecialistaVisitante->value
            : ClinicRole::Medico->value;

        $otherRole = $contractType->isVisiting()
            ? ClinicRole::Medico->value
            : ClinicRole::EspecialistaVisitante->value;

        $changed = false;

        if ($user->hasRole($otherRole)) {
            $user->removeRole($otherRole);
            $changed = true;
        }

        if (! $user->hasRole($targetRole)) {
            $user->assignRole($targetRole);
            $changed = true;
        }

        return $changed;
    }
}
