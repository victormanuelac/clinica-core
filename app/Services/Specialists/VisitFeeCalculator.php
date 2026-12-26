<?php

declare(strict_types=1);

namespace App\Services\Specialists;

use App\Enums\AppointmentStatus;
use App\Enums\DianInvoiceStatus;
use App\Enums\VisitFeeBasis;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Services\Rips\RipsChargeCalculator;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

readonly class VisitFeeCalculator
{
    public function __construct(
        private TenantContext $tenantContext,
        private AgendaCalendarDataService $calendar,
        private RipsChargeCalculator $charges,
    ) {}

    /**
     * Fechas de visita ya ocurridas y sin liquidar: las de la recurrencia y las que tienen citas.
     *
     * @return list<string>
     */
    public function pendingDates(SpecialistVisitSchedule $schedule): array
    {
        $today = CarbonImmutable::now($this->timezone())->startOfDay();
        $dates = [];
        $last = ($schedule->end_date ?? $schedule->start_date)->toDateString();
        $cursor = CarbonImmutable::parse($schedule->start_date->toDateString(), $this->timezone());

        while ($cursor->lessThanOrEqualTo($today) && $cursor->toDateString() <= $last) {
            if ($this->calendar->scheduleAppliesToDate($schedule, $cursor)) {
                $dates[] = $cursor->toDateString();
            }

            $cursor = $cursor->addDay();
        }

        $appointmentDates = $schedule->appointments()
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->where('starts_at', '<=', $today->endOfDay()->utc())
            ->pluck('starts_at')
            ->map(fn (mixed $startsAt): string => CarbonImmutable::parse($startsAt, 'UTC')->setTimezone($this->timezone())->toDateString())
            ->all();
        $settled = $schedule->settlements()
            ->get(['visit_date'])
            ->map(static fn ($settlement): string => $settlement->visit_date->toDateString())
            ->all();
        // Antes se liquidaba la serie completa de una vez: lo anterior a ese corte ya se pagó.
        $legacyCutoff = $schedule->settled_at?->setTimezone($this->timezone())->toDateString();

        $pending = array_filter(
            array_unique([...$dates, ...$appointmentDates]),
            static fn (string $date): bool => ! in_array($date, $settled, true) && ($legacyCutoff === null || $date > $legacyCutoff),
        );
        sort($pending);

        return $pending;
    }

    /**
     * @return array{basis: VisitFeeBasis, attended: int, base: float|null, percentage: float|null, includes_medications: bool|null, amount: float}
     *
     * @throws ValidationException cuando falta un dato para calcular sin inventarlo
     */
    public function calculate(SpecialistVisitSchedule $schedule, string $visitDate): array
    {
        $professional = $schedule->professional;
        $attended = $this->attendedAppointments($schedule, $visitDate);
        $fixedFee = (float) ($professional->fixed_visit_fee ?? 0);

        if ($fixedFee > 0.0) {
            return ['basis' => VisitFeeBasis::Fixed, 'attended' => $attended->count(), 'base' => null, 'percentage' => null, 'includes_medications' => null, 'amount' => $fixedFee];
        }

        $percentage = (float) ($professional->fee_percentage ?? 0);

        if ($percentage <= 0.0) {
            $this->fail('El especialista no tiene tarifa fija ni porcentaje de honorarios. Regístrelo en su perfil o indique un valor manual.');
        }

        $open = $this->appointmentsOn($schedule, $visitDate)->count() - $attended->count();

        if ($open > 0) {
            $this->fail(sprintf('Quedan %d cita(s) de esa fecha sin cerrar. Firme la atención o márquela como inasistencia antes de liquidar.', $open));
        }

        if ($attended->isEmpty()) {
            $this->fail('No hay citas atendidas en esa fecha para liquidar por porcentaje.');
        }

        $includesMedications = $this->includesMedications($schedule);
        $amounts = $attended->map(fn (Appointment $appointment): float => $this->careValue($appointment->clinicalEncounter, $includesMedications));
        $unpriced = $amounts->filter(static fn (float $amount): bool => $amount <= 0.0)->count();

        if ($unpriced > 0) {
            $this->fail(sprintf('%d cita(s) atendida(s) no tienen factura ni tarifa registrada. Factúrelas o indique un valor manual.', $unpriced));
        }

        $base = round((float) $amounts->sum(), 2);

        return [
            'basis' => VisitFeeBasis::Percentage,
            'attended' => $attended->count(),
            'base' => $base,
            'percentage' => $percentage,
            'includes_medications' => $includesMedications,
            'amount' => round($base * $percentage / 100, 2),
        ];
    }

    public function attendedCount(SpecialistVisitSchedule $schedule, string $visitDate): int
    {
        return $this->attendedAppointments($schedule, $visitDate)->count();
    }

    /**
     * Valor de la atención que sirve de base: los servicios y, si la clínica lo activó, los medicamentos dispensados.
     */
    private function careValue(?ClinicalEncounter $encounter, bool $includesMedications): float
    {
        if ($encounter === null) {
            return 0.0;
        }

        $invoice = $encounter->healthInvoices->first(
            static fn ($invoice): bool => $invoice->dian_status === DianInvoiceStatus::Accepted,
        );

        if ($invoice !== null) {
            $total = (float) $invoice->subtotal_amount;

            return $includesMedications ? $total : max(0.0, $total - $this->charges->dispensingTotal($encounter));
        }

        $services = $this->charges->proceduresTotal($encounter);

        // Sin tarifa de servicios la visita queda bloqueada: los medicamentos solos no son la base completa.
        return $includesMedications && $services > 0.0
            ? $services + $this->charges->dispensingTotal($encounter)
            : $services;
    }

    private function includesMedications(SpecialistVisitSchedule $schedule): bool
    {
        return (bool) Tenant::query()->whereKey($schedule->tenant_id)->value('visit_fee_includes_medications');
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function attendedAppointments(SpecialistVisitSchedule $schedule, string $visitDate): Collection
    {
        return $this->appointmentsOn($schedule, $visitDate)->filter(
            static fn (Appointment $appointment): bool => $appointment->status === AppointmentStatus::Completed
                || $appointment->clinicalEncounter?->isClosed() === true,
        );
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function appointmentsOn(SpecialistVisitSchedule $schedule, string $visitDate): Collection
    {
        $day = CarbonImmutable::parse($visitDate, $this->timezone());

        return $schedule->appointments()
            ->with(['clinicalEncounter.procedures', 'clinicalEncounter.evolution', 'clinicalEncounter.healthInvoices'])
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->get();
    }

    private function timezone(): string
    {
        $timezone = $this->tenantContext->get()->timezone ?? '';

        return $timezone !== '' ? $timezone : (string) config('clinica.display_timezone', 'America/Bogota');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['settlement_amount' => $message]);
    }
}
