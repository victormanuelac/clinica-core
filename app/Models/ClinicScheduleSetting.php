<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ClinicScheduleSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $slot_interval_minutes
 * @property int $grid_start_hour
 * @property int $grid_end_hour
 * @property array<int|string, array{enabled: bool, shifts: array<int, array{start: string, end: string}>}> $business_hours
 * @property string|null $default_consulting_room
 * @property bool $allow_double_booking
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'slot_interval_minutes',
    'grid_start_hour',
    'grid_end_hour',
    'business_hours',
    'default_consulting_room',
    'allow_double_booking',
])]
class ClinicScheduleSetting extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicScheduleSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot_interval_minutes' => 'integer',
            'grid_start_hour' => 'integer',
            'grid_end_hour' => 'integer',
            'business_hours' => 'array',
            'allow_double_booking' => 'boolean',
        ];
    }

    /**
     * Horario base semanal de la IPS (1 = lunes .. 7 = domingo).
     *
     * @return array<int|string, array{enabled: bool, shifts: array<int, array{start: string, end: string}>}>
     */
    public static function defaultBusinessHours(): array
    {
        $weekday = [
            'enabled' => true,
            'shifts' => [
                ['start' => '07:00', 'end' => '12:00'],
                ['start' => '14:00', 'end' => '19:00'],
            ],
        ];

        return [
            '1' => $weekday,
            '2' => $weekday,
            '3' => $weekday,
            '4' => $weekday,
            '5' => $weekday,
            '6' => [
                'enabled' => true,
                'shifts' => [
                    ['start' => '08:00', 'end' => '13:00'],
                ],
            ],
            '7' => [
                'enabled' => false,
                'shifts' => [],
            ],
        ];
    }

    /**
     * Retorna la configuración persistida o una instancia en memoria con valores predeterminados.
     */
    public static function resolveForCurrentTenant(?int $tenantId = null): self
    {
        $existing = self::query()->first();

        if ($existing instanceof self) {
            return $existing;
        }

        return new self([
            'tenant_id' => $tenantId,
            'slot_interval_minutes' => 15,
            'grid_start_hour' => 7,
            'grid_end_hour' => 20,
            'business_hours' => self::defaultBusinessHours(),
            'default_consulting_room' => 'Consultorio 101',
            'allow_double_booking' => false,
        ]);
    }

    /**
     * @return array{enabled: bool, shifts: array<int, array{start: string, end: string}>}
     */
    public function hoursForIsoWeekday(int $isoWeekday): array
    {
        $key = (string) $isoWeekday;
        $defaults = self::defaultBusinessHours();
        $hours = $this->business_hours ?? $defaults;

        return $hours[$key] ?? ($hours[$isoWeekday] ?? ($defaults[$key] ?? ['enabled' => false, 'shifts' => []]));
    }
}
