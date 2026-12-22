<?php

declare(strict_types=1);

use App\Actions\Appointments\SaveClinicScheduleSettingsAction;
use App\Models\ClinicScheduleSetting;
use App\Models\ConsultingRoom;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Ajustes de agenda')] class extends Component
{
    public int $slot_interval_minutes = 15;

    public int $grid_start_hour = 7;

    public int $grid_end_hour = 20;

    public string $default_consulting_room = '';

    public bool $allow_double_booking = false;

    /**
     * @var array<string, array{enabled: bool, shifts: array<int, array{start: string, end: string}>}>
     */
    public array $business_hours = [];

    public function mount(): void
    {
        $this->authorize('viewAny', ClinicScheduleSetting::class);

        $settings = ClinicScheduleSetting::resolveForCurrentTenant(app(TenantContext::class)->id());
        $this->slot_interval_minutes = $settings->slot_interval_minutes;
        $this->grid_start_hour = $settings->grid_start_hour;
        $this->grid_end_hour = $settings->grid_end_hour;
        $this->default_consulting_room = (string) ($settings->default_consulting_room ?? '');
        $this->allow_double_booking = $settings->allow_double_booking;
        $this->business_hours = $settings->business_hours ?? ClinicScheduleSetting::defaultBusinessHours();
    }

    public function toggleDay(string $dayKey): void
    {
        $this->authorize('update', ClinicScheduleSetting::class);

        $current = $this->business_hours[$dayKey] ?? ['enabled' => false, 'shifts' => []];
        $nextEnabled = ! (bool) ($current['enabled'] ?? false);
        $shifts = is_array($current['shifts'] ?? null) ? $current['shifts'] : [];

        if ($nextEnabled && $shifts === []) {
            $shifts = [['start' => '08:00', 'end' => '17:00']];
        }

        $this->business_hours[$dayKey] = [
            'enabled' => $nextEnabled,
            'shifts' => $shifts,
        ];
    }

    public function addShift(string $dayKey): void
    {
        $this->authorize('update', ClinicScheduleSetting::class);

        $current = $this->business_hours[$dayKey] ?? ['enabled' => true, 'shifts' => []];
        $shifts = is_array($current['shifts'] ?? null) ? $current['shifts'] : [];
        $shifts[] = ['start' => '14:00', 'end' => '18:00'];

        $this->business_hours[$dayKey] = [
            'enabled' => true,
            'shifts' => $shifts,
        ];
    }

    public function removeShift(string $dayKey, int $index): void
    {
        $this->authorize('update', ClinicScheduleSetting::class);

        $current = $this->business_hours[$dayKey] ?? ['enabled' => false, 'shifts' => []];
        $shifts = is_array($current['shifts'] ?? null) ? $current['shifts'] : [];
        unset($shifts[$index]);
        $shifts = array_values($shifts);

        $this->business_hours[$dayKey] = [
            'enabled' => $shifts !== [] && (bool) ($current['enabled'] ?? false),
            'shifts' => $shifts,
        ];
    }

    public function saveSettings(SaveClinicScheduleSettingsAction $action): void
    {
        $this->authorize('update', ClinicScheduleSetting::class);

        $validated = $this->validate([
            'slot_interval_minutes' => ['required', 'integer', 'in:15,20,30,60'],
            'grid_start_hour' => ['required', 'integer', 'min:5', 'max:11'],
            'grid_end_hour' => ['required', 'integer', 'min:13', 'max:22', 'gt:grid_start_hour'],
            'default_consulting_room' => ['nullable', 'string', 'max:64'],
            'allow_double_booking' => ['boolean'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $saved = $action->handle([
            'slot_interval_minutes' => (int) $validated['slot_interval_minutes'],
            'grid_start_hour' => (int) $validated['grid_start_hour'],
            'grid_end_hour' => (int) $validated['grid_end_hour'],
            'business_hours' => $this->business_hours,
            'default_consulting_room' => $validated['default_consulting_room'] ?? null,
            'allow_double_booking' => (bool) $validated['allow_double_booking'],
        ], $user);

        $this->business_hours = $saved->business_hours;

        Flux::toast(variant: 'success', text: 'Configuración de agenda guardada.');
    }

    /**
     * @return Collection<int, ConsultingRoom>
     */
    #[Computed]
    public function consultingRooms(): Collection
    {
        return ConsultingRoom::query()
            ->with(['professionals.user'])
            ->active()
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function weekdayLabels(): array
    {
        return [
            '1' => 'Lunes',
            '2' => 'Martes',
            '3' => 'Miércoles',
            '4' => 'Jueves',
            '5' => 'Viernes',
            '6' => 'Sábado',
            '7' => 'Domingo',
        ];
    }
};
