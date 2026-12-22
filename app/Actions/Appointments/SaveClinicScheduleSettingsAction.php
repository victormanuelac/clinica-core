<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ClinicScheduleSetting;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SaveClinicScheduleSettingsAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     slot_interval_minutes: int,
     *     grid_start_hour: int,
     *     grid_end_hour: int,
     *     business_hours: array<int|string, array<string, mixed>>,
     *     default_consulting_room?: string|null,
     *     allow_double_booking?: bool,
     * }  $data
     */
    public function handle(array $data, User $actor): ClinicScheduleSetting
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No hay clínica activa para guardar la configuración de agenda.');
        }

        if ($data['grid_end_hour'] <= $data['grid_start_hour']) {
            throw ValidationException::withMessages([
                'grid_end_hour' => 'La hora de cierre de la grilla debe ser posterior a la hora de apertura.',
            ]);
        }

        $normalizedHours = $this->validateAndNormalizeBusinessHours($data['business_hours']);
        $defaultRoom = trim((string) ($data['default_consulting_room'] ?? ''));

        return DB::transaction(function () use ($data, $normalizedHours, $defaultRoom, $actor, $tenantId): ClinicScheduleSetting {
            $setting = ClinicScheduleSetting::query()->updateOrCreate(
                ['tenant_id' => $tenantId],
                [
                    'slot_interval_minutes' => $data['slot_interval_minutes'],
                    'grid_start_hour' => $data['grid_start_hour'],
                    'grid_end_hour' => $data['grid_end_hour'],
                    'business_hours' => $normalizedHours,
                    'default_consulting_room' => $defaultRoom !== '' ? $defaultRoom : null,
                    'allow_double_booking' => (bool) ($data['allow_double_booking'] ?? false),
                ],
            );

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $setting,
                actor: $actor,
                metadata: [
                    'slot_interval_minutes' => $setting->slot_interval_minutes,
                    'grid_start_hour' => $setting->grid_start_hour,
                    'grid_end_hour' => $setting->grid_end_hour,
                    'allow_double_booking' => $setting->allow_double_booking,
                ],
                tenantId: $tenantId,
            );

            return $setting;
        });
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $businessHours
     * @return array<int|string, array{enabled: bool, shifts: array<int, array{start: string, end: string}>}>
     */
    private function validateAndNormalizeBusinessHours(array $businessHours): array
    {
        $normalized = [];

        for ($day = 1; $day <= 7; $day++) {
            $key = (string) $day;
            $entry = $businessHours[$key] ?? ($businessHours[$day] ?? []);
            $enabled = (bool) ($entry['enabled'] ?? false);
            $rawShifts = is_array($entry['shifts'] ?? null) ? $entry['shifts'] : [];
            $cleanShifts = [];

            foreach ($rawShifts as $shift) {
                if (! is_array($shift)) {
                    continue;
                }

                $start = trim((string) ($shift['start'] ?? ''));
                $end = trim((string) ($shift['end'] ?? ''));

                if ($start === '' || $end === '') {
                    continue;
                }

                if (preg_match('/^\d{2}:\d{2}$/', $start) !== 1 || preg_match('/^\d{2}:\d{2}$/', $end) !== 1) {
                    throw ValidationException::withMessages([
                        'business_hours' => 'Cada franja horaria debe tener formato HH:MM válido.',
                    ]);
                }

                if ($end <= $start) {
                    throw ValidationException::withMessages([
                        'business_hours' => 'En cada franja horaria, la hora de cierre debe ser posterior a la de inicio.',
                    ]);
                }

                $cleanShifts[] = ['start' => $start, 'end' => $end];
            }

            usort($cleanShifts, static fn (array $a, array $b): int => strcmp($a['start'], $b['start']));

            for ($i = 1, $totalShifts = count($cleanShifts); $i < $totalShifts; $i++) {
                if ($cleanShifts[$i]['start'] < $cleanShifts[$i - 1]['end']) {
                    throw ValidationException::withMessages([
                        'business_hours' => 'Las franjas horarias de un mismo día no pueden superponerse.',
                    ]);
                }
            }

            $normalized[$key] = [
                'enabled' => $enabled && $cleanShifts !== [],
                'shifts' => $enabled ? $cleanShifts : [],
            ];
        }

        return $normalized;
    }
}
