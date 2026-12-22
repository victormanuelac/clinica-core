<?php

declare(strict_types=1);

namespace App\Actions\Specialists;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\VisitScheduleStatus;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SaveVisitScheduleAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     professional_id: int,
     *     start_date: string,
     *     end_date?: string|null,
     *     start_time: string,
     *     end_time: string,
     *     recurrence_rule?: array<string, mixed>|null,
     *     max_slots: int,
     *     slot_duration_minutes?: int,
     *     status?: string|VisitScheduleStatus,
     *     consulting_room?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function handle(array $data, User $actor, ?SpecialistVisitSchedule $existing = null): SpecialistVisitSchedule
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No hay clínica activa en contexto para programar jornadas de especialista.');
        }

        return DB::transaction(function () use ($data, $actor, $existing, $tenantId): SpecialistVisitSchedule {
            $professional = Professional::query()
                ->active()
                ->findOrFail($data['professional_id']);

            if (! $professional->isVisitingSpecialist()) {
                throw ValidationException::withMessages([
                    'professional_id' => 'El profesional seleccionado no está configurado como especialista visitante recurrente.',
                ]);
            }

            $status = $data['status'] ?? VisitScheduleStatus::Published;
            $resolvedStatus = $status instanceof VisitScheduleStatus
                ? $status
                : VisitScheduleStatus::from($status);

            $payload = [
                'tenant_id' => $tenantId,
                'professional_id' => $professional->id,
                'start_date' => $data['start_date'],
                'end_date' => ($data['end_date'] ?? '') !== '' ? $data['end_date'] : null,
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'recurrence_rule' => $data['recurrence_rule'] ?? null,
                'max_slots' => $data['max_slots'],
                'slot_duration_minutes' => $data['slot_duration_minutes'] ?? 20,
                'status' => $resolvedStatus,
                'consulting_room' => ($data['consulting_room'] ?? '') !== '' ? trim((string) $data['consulting_room']) : null,
                'notes' => ($data['notes'] ?? '') !== '' ? trim((string) $data['notes']) : null,
            ];

            if ($existing instanceof SpecialistVisitSchedule) {
                $existing->update($payload);
                $schedule = $existing;
                $action = AuditAction::Update;
            } else {
                $schedule = SpecialistVisitSchedule::query()->create($payload);
                $action = AuditAction::Create;
            }

            $this->auditLog->handle(
                action: $action,
                auditable: $schedule,
                actor: $actor,
                metadata: [
                    'professional_id' => $professional->id,
                    'status' => $schedule->status->value,
                    'max_slots' => $schedule->max_slots,
                ],
                tenantId: $tenantId,
            );

            return $schedule;
        });
    }
}
