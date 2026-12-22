<?php

declare(strict_types=1);

use App\Enums\ClinicPermission;
use App\Models\Appointment;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

return new #[Title('Calendario general y vencimientos')] class extends Component
{
    #[Url(as: 'fecha')]
    public string $selectedDate = '';

    #[Url(as: 'vista')]
    public string $view = 'month';

    #[Url(as: 'citas')]
    public bool $showAppointments = true;

    #[Url(as: 'visitantes')]
    public bool $showVisitingSchedules = true;

    #[Url(as: 'muv')]
    public bool $showRipsDeadlines = true;

    public function mount(): void
    {
        $this->authorize('viewAny', Appointment::class);

        if ($this->selectedDate === '') {
            $this->selectedDate = CarbonImmutable::now($this->displayTimezone())->toDateString();
        }

        if (! in_array($this->view, ['month', 'list'], true)) {
            $this->view = 'month';
        }
    }

    public function navigateMonth(int $direction): void
    {
        $next = $this->anchorDate()->addMonths($direction);
        $this->selectedDate = $next->toDateString();
    }

    public function goToday(): void
    {
        $this->selectedDate = CarbonImmutable::now($this->displayTimezone())->toDateString();
    }

    #[Computed]
    public function canViewRips(): bool
    {
        return Auth::user()?->can(ClinicPermission::RipsView->value) ?? false;
    }

    /**
     * @return array{
     *     events: array<int, array<string, mixed>>,
     *     counts: array{appointments: int, visiting_schedules: int, rips_deadlines: int},
     *     monthWeeks: array<int, array<int, CarbonImmutable>>,
     *     monthLabel: string,
     *     anchorDate: CarbonImmutable,
     * }
     */
    #[Computed]
    public function calendarData(): array
    {
        $anchor = $this->anchorDate();
        $rangeStart = $anchor->startOfMonth();
        $rangeEnd = $anchor->endOfMonth();

        $sources = [];

        if ($this->showAppointments) {
            $sources[] = 'appointments';
        }

        if ($this->showVisitingSchedules) {
            $sources[] = 'visiting_schedules';
        }

        if ($this->showRipsDeadlines && $this->canViewRips()) {
            $sources[] = 'rips_deadlines';
        }

        $events = app(AgendaCalendarDataService::class)->unifiedCalendarEvents(
            $rangeStart,
            $rangeEnd,
            $sources,
            $this->displayTimezone(),
        );

        $counts = [
            'appointments' => 0,
            'visiting_schedules' => 0,
            'rips_deadlines' => 0,
        ];

        foreach ($events as $event) {
            if (isset($counts[$event['source']])) {
                $counts[$event['source']]++;
            }
        }

        $gridStart = $rangeStart->startOfWeek(CarbonInterface::MONDAY);
        $gridEnd = $rangeEnd->endOfWeek(CarbonInterface::SUNDAY);
        $cursor = $gridStart;
        $monthWeeks = [];
        $week = [];

        while ($cursor->lessThanOrEqualTo($gridEnd)) {
            $week[] = $cursor;

            if (count($week) === 7) {
                $monthWeeks[] = $week;
                $week = [];
            }

            $cursor = $cursor->addDay();
        }

        $localized = $anchor->locale('es');
        $monthLabel = $localized instanceof CarbonInterface
            ? ucfirst($localized->translatedFormat('F Y'))
            : $anchor->format('Y-m');

        return [
            'events' => $events,
            'counts' => $counts,
            'monthWeeks' => $monthWeeks,
            'monthLabel' => $monthLabel,
            'anchorDate' => $anchor,
        ];
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }

    private function anchorDate(): CarbonImmutable
    {
        $tz = $this->displayTimezone();

        if ($this->selectedDate !== '') {
            return CarbonImmutable::parse($this->selectedDate, $tz)->startOfDay();
        }

        return CarbonImmutable::now($tz)->startOfDay();
    }
};
