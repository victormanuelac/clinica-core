<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SaveConsultingRoomAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private TenantQuotaService $quotaService,
    ) {}

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     floor_or_wing?: string|null,
     *     specialty_focus?: string|null,
     *     is_active?: bool,
     *     professional_ids?: array<int, int|string>,
     *     primary_professional_id?: int|string|null,
     * }  $data
     */
    public function handle(array $data, User $actor, ?ConsultingRoom $existing = null): ConsultingRoom
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            throw new RuntimeException('No hay clínica activa para gestionar consultorios.');
        }

        $tenantId = $tenant->id;
        $code = mb_strtoupper(trim($data['code']));
        $name = trim($data['name']);

        return DB::transaction(function () use ($data, $actor, $existing, $tenant, $tenantId, $code, $name): ConsultingRoom {
            $targetActive = (bool) ($data['is_active'] ?? true);

            if ($targetActive && (! $existing instanceof ConsultingRoom || ! $existing->is_active)) {
                $this->quotaService->assertCanAddConsultingRoom($tenant);
            }
            $duplicateCode = ConsultingRoom::query()
                ->where('code', $code)
                ->when($existing instanceof ConsultingRoom, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();

            if ($duplicateCode) {
                throw ValidationException::withMessages([
                    'code' => 'Ya existe otro consultorio con este código en la clínica.',
                ]);
            }

            $duplicateName = ConsultingRoom::query()
                ->where('name', $name)
                ->when($existing instanceof ConsultingRoom, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();

            if ($duplicateName) {
                throw ValidationException::withMessages([
                    'name' => 'Ya existe otro consultorio con este nombre en la clínica.',
                ]);
            }

            $floorOrWing = trim((string) ($data['floor_or_wing'] ?? ''));
            $specialtyFocus = trim((string) ($data['specialty_focus'] ?? ''));

            $payload = [
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $name,
                'floor_or_wing' => $floorOrWing !== '' ? $floorOrWing : null,
                'specialty_focus' => $specialtyFocus !== '' ? $specialtyFocus : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            if ($existing instanceof ConsultingRoom) {
                $existing->update($payload);
                $room = $existing;
                $action = AuditAction::Update;
            } else {
                $room = ConsultingRoom::query()->create($payload);
                $action = AuditAction::Create;
            }

            if (array_key_exists('professional_ids', $data)) {
                $rawIds = array_map('intval', $data['professional_ids']);
                $rawPrimary = $data['primary_professional_id'] ?? null;
                $primaryProfId = $rawPrimary !== null && $rawPrimary !== ''
                    ? (int) $rawPrimary
                    : null;

                if ($primaryProfId !== null && ! in_array($primaryProfId, $rawIds, true)) {
                    $rawIds[] = $primaryProfId;
                }

                $validProfIds = Professional::query()
                    ->whereIn('id', array_values(array_unique($rawIds)))
                    ->pluck('id')
                    ->all();

                $syncPayload = [];

                foreach ($validProfIds as $profId) {
                    $syncPayload[$profId] = [
                        'tenant_id' => $tenantId,
                        'is_primary' => $primaryProfId === $profId,
                    ];
                }

                $room->professionals()->sync($syncPayload);
            }

            $this->auditLog->handle(
                action: $action,
                auditable: $room,
                actor: $actor,
                metadata: [
                    'code' => $room->code,
                    'is_active' => $room->is_active,
                    'assigned_professionals_count' => $room->professionals()->count(),
                ],
                tenantId: $tenantId,
            );

            return $room->fresh(['professionals.user']) ?? $room;
        });
    }
}
