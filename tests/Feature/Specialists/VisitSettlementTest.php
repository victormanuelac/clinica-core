<?php

declare(strict_types=1);

use App\Actions\Integrations\RetryErpSyncLogAction;
use App\Actions\Specialists\SettleVisitingScheduleFeesAction;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicRole;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\VisitFeeBasis;
use App\Enums\VisitScheduleStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\SpecialistVisitSettlement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Specialists\VisitFeeCalculator;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    // Viernes 20 de noviembre de 2026: la jornada ya tuvo los viernes 6 y 20.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00', 'America/Bogota'));
    $this->tenant = Tenant::factory()->create(['timezone' => 'America/Bogota']);
    $this->actor = User::factory()->create();
    app(TenantContext::class)->set($this->tenant);
    $this->settle = app(SettleVisitingScheduleFeesAction::class);
});

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

/**
 * @param  array<string, mixed>  $professional
 * @param  array<string, mixed>  $schedule
 */
function visitSchedule(Tenant $tenant, array $professional, array $schedule = []): SpecialistVisitSchedule
{
    return SpecialistVisitSchedule::factory()->for($tenant)->create([
        'professional_id' => Professional::factory()->for($tenant)->visitingSpecialist()->create($professional)->id,
        'start_date' => '2026-11-01',
        'end_date' => '2027-01-31',
        'status' => VisitScheduleStatus::Confirmed,
        ...$schedule,
    ]);
}

function attendedVisit(SpecialistVisitSchedule $schedule, string $startsAt, ?string $value): ClinicalEncounter
{
    $start = CarbonImmutable::parse($startsAt, 'America/Bogota')->utc();
    $appointment = Appointment::factory()->create([
        'tenant_id' => $schedule->tenant_id,
        'professional_id' => $schedule->professional_id,
        'visit_schedule_id' => $schedule->id,
        'starts_at' => $start,
        'ends_at' => $start->addMinutes(20),
        'status' => AppointmentStatus::Completed,
    ]);
    $encounter = ClinicalEncounter::factory()->create([
        'tenant_id' => $schedule->tenant_id,
        'patient_id' => $appointment->patient_id,
        'professional_id' => $schedule->professional_id,
        'appointment_id' => $appointment->id,
        'status' => EncounterStatus::Open,
    ]);
    ClinicalProcedure::factory()->create(['tenant_id' => $schedule->tenant_id, 'encounter_id' => $encounter->id, 'quantity' => 1, 'unit_value' => $value]);

    return $encounter;
}

test('a recurring schedule is settled one visit at a time and stays active', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => '350000.00', 'fee_percentage' => null]);
    $calculator = app(VisitFeeCalculator::class);

    expect($calculator->pendingDates($schedule))->toBe(['2026-11-06', '2026-11-20']);

    $first = $this->settle->handle($schedule, '2026-11-06', $this->actor);
    $second = $this->settle->handle($schedule, '2026-11-20', $this->actor);

    expect([$first->amount, $second->amount])->toBe(['350000.00', '350000.00'])
        ->and($first->basis)->toBe(VisitFeeBasis::Fixed)
        ->and($schedule->fresh()->status)->toBe(VisitScheduleStatus::Confirmed)
        ->and($calculator->pendingDates($schedule))->toBe([]);
});

test('a visit is never settled twice, in the future or outside the schedule', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => '350000.00']);
    $this->settle->handle($schedule, '2026-11-06', $this->actor);

    foreach (['2026-11-06', '2026-12-04', '2026-11-10'] as $date) {
        expect(fn () => $this->settle->handle($schedule, $date, $this->actor))->toThrow(ValidationException::class);
    }

    expect($schedule->settlements()->count())->toBe(1);
});

test('percentage uses only the visits of that date and prefers the accepted invoice', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '50.00']);
    attendedVisit($schedule, '2026-11-06 09:00', '100000.00');
    $invoiced = attendedVisit($schedule, '2026-11-06 10:00', '100000.00');
    attendedVisit($schedule, '2026-11-20 09:00', '900000.00');
    ClinicalEvolution::factory()->for($this->tenant)->create([
        'encounter_id' => $invoiced->id,
        'prescriptions_encrypted' => [['medication' => 'Losartán', 'quantity' => 10, 'unit_value' => '1000.00']],
    ]);
    // La rechazada no cuenta; de la aceptada se descuentan 10.000 de medicamentos.
    HealthInvoice::factory()->for($this->tenant)->create(['encounter_id' => $invoiced->id, 'dian_status' => DianInvoiceStatus::Rejected, 'subtotal_amount' => '999999.00']);
    HealthInvoice::factory()->for($this->tenant)->create(['encounter_id' => $invoiced->id, 'dian_status' => DianInvoiceStatus::Accepted, 'subtotal_amount' => '130000.00']);

    $settlement = $this->settle->handle($schedule, '2026-11-06', $this->actor);

    expect($settlement->base_amount)->toBe('220000.00')
        ->and($settlement->amount)->toBe('110000.00')
        ->and($settlement->attended_appointments_count)->toBe(2);
});

test('missing data blocks the calculation instead of inventing it, and a manual value is allowed', function (): void {
    $unpriced = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '60.00']);
    attendedVisit($unpriced, '2026-11-06 09:00', null);
    $withoutTerms = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => null]);
    attendedVisit($withoutTerms, '2026-11-06 09:00', '100000.00');
    $unfinished = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '60.00']);
    attendedVisit($unfinished, '2026-11-06 09:00', '100000.00')->appointment?->update(['status' => AppointmentStatus::Arrived]);

    foreach ([$unpriced, $withoutTerms, $unfinished] as $schedule) {
        expect(fn () => $this->settle->handle($schedule, '2026-11-06', $this->actor))->toThrow(ValidationException::class);
    }

    $manual = $this->settle->handle($unpriced, '2026-11-06', $this->actor, 200000.0);

    expect($manual->basis)->toBe(VisitFeeBasis::Manual)
        ->and($manual->amount)->toBe('200000.00')
        ->and(fn () => $this->settle->handle($unpriced, '2026-11-20', $this->actor, 0.0))->toThrow(ValidationException::class);
});

test('a series settled before the per-visit detail only offers later dates', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => '350000.00'], [
        'status' => VisitScheduleStatus::Completed,
        'settlement_amount' => '350000.00',
        'settled_at' => CarbonImmutable::parse('2026-11-10 12:00', 'America/Bogota')->utc(),
    ]);

    expect(app(VisitFeeCalculator::class)->pendingDates($schedule))->toBe(['2026-11-20']);
});

test('each visit creates its own payable in Fluvia and can be retried', function (): void {
    config(['services.fluvia.driver' => 'null']);
    ErpConnection::factory()->for($this->tenant)->create(['is_active' => true, 'api_token_encrypted' => 'token']);
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => '350000.00']);
    $this->settle->handle($schedule, '2026-11-06', $this->actor);
    $second = $this->settle->handle($schedule, '2026-11-20', $this->actor);

    $references = ErpSyncLog::query()->orderBy('id')->get()->map(fn (ErpSyncLog $log): string => $log->payload_summary['schedule_reference'])->all();
    expect($references)->toBe(["VIS-{$schedule->id}-20261106", "VIS-{$schedule->id}-20261120"])
        ->and(SpecialistVisitSettlement::query()->whereNull('fluvia_payable_id')->count())->toBe(0);

    $second->update(['fluvia_payable_id' => null]);
    app(RetryErpSyncLogAction::class)->handle(ErpSyncLog::query()->latest('id')->firstOrFail(), $this->actor);

    expect($second->fresh()->fluvia_payable_id)->not->toBeNull();
});

test('another clinic cannot settle the schedule', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => '350000.00']);
    app(TenantContext::class)->set(Tenant::factory()->create());

    expect(fn () => $this->settle->handle($schedule, '2026-11-06', $this->actor))->toThrow(RuntimeException::class);
});

test('the clinic decides whether dispensed medications count, without changing settled visits', function (): void {
    $schedule = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '60.00']);

    foreach (['2026-11-06 09:00', '2026-11-20 09:00'] as $startsAt) {
        $encounter = attendedVisit($schedule, $startsAt, '100000.00');
        ClinicalEvolution::factory()->for($this->tenant)->create([
            'encounter_id' => $encounter->id,
            'prescriptions_encrypted' => [['medication' => 'Losartán', 'quantity' => 10, 'unit_value' => '5000.00']],
        ]);
    }

    $before = $this->settle->handle($schedule, '2026-11-06', $this->actor);
    $this->tenant->update(['visit_fee_includes_medications' => true]);
    $after = $this->settle->handle($schedule, '2026-11-20', $this->actor);

    expect([$before->fresh()->amount, $before->fresh()->includes_medications])->toBe(['60000.00', false])
        ->and([$after->base_amount, $after->amount, $after->includes_medications])->toBe(['150000.00', '90000.00', true]);
});

test('including medications uses the whole accepted invoice but never replaces a missing service price', function (): void {
    $this->tenant->update(['visit_fee_includes_medications' => true]);
    $prescription = [['medication' => 'Losartán', 'quantity' => 10, 'unit_value' => '5000.00']];
    $invoiced = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '50.00']);
    $encounter = attendedVisit($invoiced, '2026-11-06 09:00', '100000.00');
    ClinicalEvolution::factory()->for($this->tenant)->create(['encounter_id' => $encounter->id, 'prescriptions_encrypted' => $prescription]);
    HealthInvoice::factory()->for($this->tenant)->create(['encounter_id' => $encounter->id, 'dian_status' => DianInvoiceStatus::Accepted, 'subtotal_amount' => '150000.00']);
    $unpriced = visitSchedule($this->tenant, ['fixed_visit_fee' => null, 'fee_percentage' => '50.00']);
    $withoutPrice = attendedVisit($unpriced, '2026-11-06 09:00', null);
    ClinicalEvolution::factory()->for($this->tenant)->create(['encounter_id' => $withoutPrice->id, 'prescriptions_encrypted' => $prescription]);

    expect($this->settle->handle($invoiced, '2026-11-06', $this->actor)->amount)->toBe('75000.00')
        ->and(fn () => $this->settle->handle($unpriced, '2026-11-06', $this->actor))->toThrow(ValidationException::class);
});

test('only the clinic administrator changes the rule, only for that clinic and with an audit record', function (): void {
    $other = Tenant::factory()->create();
    $admin = User::factory()->create();
    $billing = User::factory()->create();
    $this->tenant->users()->attach([$admin->id, $billing->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($this->tenant);
    app(TenantContext::class)->set($this->tenant);
    $admin->assignRole(ClinicRole::AdminIps->value);
    $billing->assignRole(ClinicRole::Facturador->value);
    config(['tenancy.base_domain' => 'clinica.test', 'tenancy.central_domains' => ['clinica.test', 'localhost']]);
    $url = "http://{$this->tenant->subdomain}.clinica.test/settings/clinic";

    $this->actingAs($admin)->get($url)->assertOk()->assertSee('Incluir los medicamentos en el porcentaje');
    $this->actingAs($billing)->get($url)->assertForbidden();
    app(TenantContext::class)->set($this->tenant);

    $this->actingAs($billing);
    Livewire::test('pages::settings.clinic')->assertForbidden();

    $this->actingAs($admin);
    Livewire::test('pages::settings.clinic')
        ->assertSet('visit_fee_includes_medications', false)
        ->assertSee(route('clinic-settings.edit'))
        ->set('visit_fee_includes_medications', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->tenant->fresh()->visit_fee_includes_medications)->toBeTrue()
        ->and($other->fresh()->visit_fee_includes_medications)->toBeFalse()
        ->and(AuditLog::query()->where('auditable_type', $this->tenant->getMorphClass())->where('auditable_id', $this->tenant->id)->count())->toBe(1);
});
