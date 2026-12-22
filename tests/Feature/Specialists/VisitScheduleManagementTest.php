<?php

declare(strict_types=1);

use App\Actions\Specialists\SaveVisitScheduleAction;
use App\Actions\Specialists\TransitionVisitScheduleStatusAction;
use App\Enums\ClinicRole;
use App\Enums\ProfessionalContractType;
use App\Enums\VisitScheduleStatus;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('coordinator can publish a visiting specialist schedule and transition its lifecycle', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-esp']);
    $coordinator = User::factory()->create();
    $specialistUser = User::factory()->create(['name' => 'Dra. Sofía Restrepo']);

    $tenant->users()->attach([$coordinator->id, $specialistUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($coordinator, $specialistUser, $tenant): void {
        $coordinator->assignRole(ClinicRole::Recepcion->value);

        $specialist = Professional::factory()->visitingSpecialist()->for($tenant)->create([
            'user_id' => $specialistUser->id,
            'specialty' => 'Cardiología',
        ]);

        $this->actingAs($coordinator);

        Livewire::test('pages::specialists.index')
            ->set('showForm', true)
            ->set('professional_id', (string) $specialist->id)
            ->set('start_date', now()->addDays(2)->toDateString())
            ->set('start_time', '08:00')
            ->set('end_time', '12:00')
            ->set('recurrence_preset', 'first_third_friday')
            ->set('max_slots', 10)
            ->set('slot_duration_minutes', 20)
            ->set('consulting_room', 'Consultorio 302')
            ->call('saveSchedule')
            ->assertHasNoErrors();

        $schedule = SpecialistVisitSchedule::query()->first();

        expect($schedule)->not->toBeNull()
            ->and($schedule->status)->toBe(VisitScheduleStatus::Published)
            ->and($schedule->max_slots)->toBe(10);

        Livewire::test('pages::specialists.index')
            ->call('transitionStatus', $schedule->id, VisitScheduleStatus::Confirmed->value)
            ->assertHasNoErrors();

        $schedule->refresh();
        expect($schedule->status)->toBe(VisitScheduleStatus::Confirmed);

        $transitionAction = app(TransitionVisitScheduleStatusAction::class);
        $completed = $transitionAction->handle($schedule, VisitScheduleStatus::Completed, $coordinator);
        expect($completed->status)->toBe(VisitScheduleStatus::Completed);

        expect(fn () => $transitionAction->handle($completed, VisitScheduleStatus::Published, $coordinator))
            ->toThrow(ValidationException::class);
    });

    $this->actingAs($coordinator)
        ->get('http://ips-esp.clinica.test/especialistas')
        ->assertOk()
        ->assertSee('Dra. Sofía Restrepo');
});

test('staff professional cannot be assigned a visiting specialist schedule', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-esp-staff']);
    $admin = User::factory()->create();
    $staffUser = User::factory()->create();
    $tenant->users()->attach([$admin->id, $staffUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $staffUser, $tenant): void {
        $admin->assignRole(ClinicRole::AdminIps->value);

        $staff = Professional::factory()->for($tenant)->create([
            'user_id' => $staffUser->id,
            'contract_type' => ProfessionalContractType::Staff,
        ]);

        expect(fn () => app(SaveVisitScheduleAction::class)->handle([
            'professional_id' => $staff->id,
            'start_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '12:00',
            'max_slots' => 8,
        ], $admin))->toThrow(ValidationException::class);
    });
});

test('visiting schedules remain strictly isolated across tenants and auditor cannot create them', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-esp-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-esp-b']);

    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $auditorA = User::factory()->create();

    $tenantA->users()->attach([$userA->id, $auditorA->id], ['is_active' => true]);
    $tenantB->users()->attach($userB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($userA, $auditorA, $tenantA): void {
        $userA->assignRole(ClinicRole::Recepcion->value);
        $auditorA->assignRole(ClinicRole::Auditor->value);

        SpecialistVisitSchedule::factory()->for($tenantA)->create([
            'consulting_room' => 'Sala Cardiopatía Tenant A',
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($userB): void {
        $userB->assignRole(ClinicRole::Recepcion->value);
        $this->actingAs($userB);

        Livewire::test('pages::specialists.index')
            ->assertDontSee('Sala Cardiopatía Tenant A');
    });

    $this->actingAs($auditorA);
    app(TenantContext::class)->runForTenant($tenantA, function (): void {
        Livewire::test('pages::specialists.index')
            ->set('showForm', true)
            ->call('saveSchedule')
            ->assertForbidden();
    });
});
