<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ProfessionalContractType;
use App\Models\AuditLog;
use App\Models\ClinicScheduleSetting;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('admin can manage consulting rooms, assign staff and visiting doctors, and choose room in agenda settings', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-cons']);
    $admin = User::factory()->create(['name' => 'Admin IPS']);
    $staffUser = User::factory()->create(['name' => 'Dr. Planta']);
    $visitingUser = User::factory()->create(['name' => 'Dra. Visitante']);

    $tenant->users()->attach([$admin->id, $staffUser->id, $visitingUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $staffUser, $visitingUser, $tenant): void {
        $admin->assignRole(ClinicRole::AdminIps->value);

        $staff = Professional::factory()->for($tenant)->create([
            'user_id' => $staffUser->id,
            'contract_type' => ProfessionalContractType::Staff,
            'specialty' => 'Medicina General',
        ]);

        $visiting = Professional::factory()->visitingSpecialist()->for($tenant)->create([
            'user_id' => $visitingUser->id,
            'specialty' => 'Cardiología',
        ]);

        $this->actingAs($admin);

        // Crear consultorio y asignar médico de planta (titular) + especialista visitante
        Livewire::test('pages::consulting-rooms.index')
            ->call('startCreate')
            ->set('code', 'CONS-301')
            ->set('name', 'Consultorio 301')
            ->set('floor_or_wing', 'Piso 3')
            ->set('specialty_focus', 'Cardiología y General')
            ->set('professional_ids', [(string) $staff->id, (string) $visiting->id])
            ->set('primary_professional_id', (string) $staff->id)
            ->call('saveRoom')
            ->assertHasNoErrors();

        $room = ConsultingRoom::query()->with('professionals')->first();
        expect($room)->not->toBeNull()
            ->and($room->code)->toBe('CONS-301')
            ->and($room->name)->toBe('Consultorio 301')
            ->and($room->professionals)->toHaveCount(2);

        $primaryProf = $room->professionals->first(fn (Professional $p): bool => (bool) ($p->pivot->is_primary ?? false));
        expect($primaryProf?->id)->toBe($staff->id);

        // Código duplicado debe fallar validación
        Livewire::test('pages::consulting-rooms.index')
            ->call('startCreate')
            ->set('code', 'CONS-301')
            ->set('name', 'Otro Consultorio')
            ->call('saveRoom')
            ->assertHasErrors(['code']);

        // Editar e inactivar/activar
        Livewire::test('pages::consulting-rooms.index')
            ->call('startEdit', $room->id)
            ->set('floor_or_wing', 'Piso 3 · Ala Sur')
            ->call('saveRoom')
            ->assertHasNoErrors()
            ->call('toggleStatus', $room->id)
            ->assertHasNoErrors();

        expect($room->fresh()?->is_active)->toBeFalse();

        Livewire::test('pages::consulting-rooms.index')
            ->call('toggleStatus', $room->id)
            ->assertHasNoErrors();

        expect($room->fresh()?->is_active)->toBeTrue();

        // /agenda/ajustes muestra el consultorio creado y lo guarda como predeterminado
        Livewire::test('pages::agenda.settings')
            ->assertSee('Consultorio 301')
            ->set('default_consulting_room', 'Consultorio 301')
            ->call('saveSettings')
            ->assertHasNoErrors();

        expect(ClinicScheduleSetting::query()->first()?->default_consulting_room)->toBe('Consultorio 301');

        // /agenda prellena el consultorio principal del médico al abrir reserva en franja libre
        Livewire::test('pages::agenda.index')
            ->call('openBookingAt', now($tenant->timezone)->addDay()->toDateString(), '10:00', $staff->id)
            ->assertSet('consulting_room', 'Consultorio 301');

        $audit = AuditLog::query()
            ->where('auditable_type', ConsultingRoom::class)
            ->where('auditable_id', $room->id)
            ->where('action', AuditAction::Create)
            ->first();

        expect($audit)->not->toBeNull();
    });

    $this->actingAs($admin)
        ->get('http://ips-cons.clinica.test/consultorios')
        ->assertOk()
        ->assertSee('Consultorio 301');
});

test('admin can create and edit staff and visiting specialists with role sync and room assignments', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-med']);
    $admin = User::factory()->create();
    $existingUser = User::factory()->create(['name' => 'Dr. Existente']);
    $tenant->users()->attach([$admin->id, $existingUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $existingUser, $tenant): void {
        $admin->assignRole(ClinicRole::AdminIps->value);

        $roomA = ConsultingRoom::factory()->for($tenant)->create(['code' => 'C-101', 'name' => 'Consultorio 101']);
        $roomB = ConsultingRoom::factory()->for($tenant)->create(['code' => 'C-202', 'name' => 'Consultorio 202']);

        $this->actingAs($admin);

        // 1. Crear médico de planta con nuevo usuario clínico y consultorio principal
        Livewire::test('pages::professionals.index')
            ->call('startCreate')
            ->set('user_mode', 'new')
            ->set('name', 'Dra. Laura Gómez')
            ->set('email', 'laura.gomez@ips.test')
            ->set('password', 'ClaveSegura2026!')
            ->set('rethus_number', 'RETHUS-9001')
            ->set('specialty', 'Pediatría')
            ->set('contract_type', ProfessionalContractType::Staff->value)
            ->set('consulting_room_ids', [(string) $roomA->id, (string) $roomB->id])
            ->set('primary_consulting_room_id', (string) $roomA->id)
            ->call('saveProfessional')
            ->assertHasNoErrors();

        $staff = Professional::query()->with(['user', 'consultingRooms'])->where('rethus_number', 'RETHUS-9001')->first();
        expect($staff)->not->toBeNull()
            ->and($staff->contract_type)->toBe(ProfessionalContractType::Staff)
            ->and($staff->consultingRooms)->toHaveCount(2)
            ->and($staff->primaryConsultingRoom()?->id)->toBe($roomA->id);

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
        expect($staff->user->hasRole(ClinicRole::Medico->value))->toBeTrue();

        // 2. Crear especialista visitante vinculando usuario existente de la clínica
        Livewire::test('pages::professionals.index')
            ->call('startCreate')
            ->set('user_mode', 'existing')
            ->set('user_id', (string) $existingUser->id)
            ->set('rethus_number', 'RETHUS-9002')
            ->set('specialty', 'Dermatología')
            ->set('contract_type', ProfessionalContractType::VisitingSpecialist->value)
            ->set('fee_percentage', '60')
            ->set('consulting_room_ids', [(string) $roomB->id])
            ->set('primary_consulting_room_id', (string) $roomB->id)
            ->call('saveProfessional')
            ->assertHasNoErrors();

        $visiting = Professional::query()->with('user')->where('rethus_number', 'RETHUS-9002')->first();
        expect($visiting)->not->toBeNull()
            ->and($visiting->isVisitingSpecialist())->toBeTrue();
        expect($existingUser->fresh()->hasRole(ClinicRole::EspecialistaVisitante->value))->toBeTrue();

        // 3. Editar médico de planta para cambiar vinculación a especialista visitante
        Livewire::test('pages::professionals.index')
            ->call('startEdit', $staff->id)
            ->set('contract_type', ProfessionalContractType::VisitingSpecialist->value)
            ->set('fee_percentage', '55')
            ->set('primary_consulting_room_id', (string) $roomB->id)
            ->call('saveProfessional')
            ->assertHasNoErrors();

        $staff->refresh();
        expect($staff->isVisitingSpecialist())->toBeTrue()
            ->and($staff->primaryConsultingRoom()?->id)->toBe($roomB->id)
            ->and($staff->user->fresh()->hasRole(ClinicRole::EspecialistaVisitante->value))->toBeTrue()
            ->and($staff->user->fresh()->hasRole(ClinicRole::Medico->value))->toBeFalse();

        // 4. Inactivar médico
        Livewire::test('pages::professionals.index')
            ->call('toggleStatus', $staff->id)
            ->assertHasNoErrors();

        expect($staff->fresh()?->is_active)->toBeFalse();

        // 5. Desde el mismo módulo unificado, programar jornada para un visitante cambia a pestaña jornadas con consultorio precargado
        Livewire::test('pages::professionals.index')
            ->call('scheduleVisitFor', $visiting->id)
            ->assertSet('tab', 'jornadas')
            ->assertSet('showScheduleForm', true)
            ->assertSet('professional_id', (string) $visiting->id)
            ->assertSet('consulting_room', 'Consultorio 202')
            ->set('start_date', now()->addDays(2)->toDateString())
            ->set('start_time', '08:00')
            ->set('end_time', '12:00')
            ->set('max_slots', 8)
            ->call('saveSchedule')
            ->assertHasNoErrors();

        expect(SpecialistVisitSchedule::query()->where('professional_id', $visiting->id)->exists())->toBeTrue();
    });

    $this->actingAs($admin)
        ->get('http://ips-med.clinica.test/medicos')
        ->assertOk()
        ->assertSee('RETHUS-9001')
        ->assertSee('RETHUS-9002');
});

test('consulting rooms and professionals enforce rbac and tenant isolation', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-crud-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-crud-b']);

    $adminA = User::factory()->create();
    $receptionA = User::factory()->create();
    $adminB = User::factory()->create();

    $tenantA->users()->attach([$adminA->id, $receptionA->id], ['is_active' => true]);
    $tenantB->users()->attach($adminB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($adminA, $receptionA, $tenantA): void {
        $adminA->assignRole(ClinicRole::AdminIps->value);
        $receptionA->assignRole(ClinicRole::Recepcion->value);

        ConsultingRoom::factory()->for($tenantA)->create([
            'code' => 'CONS-TA',
            'name' => 'Consultorio Exclusivo Tenant A',
        ]);

        Professional::factory()->for($tenantA)->create([
            'rethus_number' => 'RETHUS-TENANT-A',
        ]);

        // Recepción puede ver pero no crear/editar
        $this->actingAs($receptionA);

        Livewire::test('pages::consulting-rooms.index')
            ->assertOk()
            ->assertSee('Consultorio Exclusivo Tenant A')
            ->call('saveRoom')
            ->assertForbidden();

        Livewire::test('pages::professionals.index')
            ->assertOk()
            ->assertSee('RETHUS-TENANT-A')
            ->call('saveProfessional')
            ->assertForbidden();
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($adminB): void {
        $adminB->assignRole(ClinicRole::AdminIps->value);
        $this->actingAs($adminB);

        Livewire::test('pages::consulting-rooms.index')
            ->assertDontSee('Consultorio Exclusivo Tenant A');

        Livewire::test('pages::professionals.index')
            ->assertDontSee('RETHUS-TENANT-A');
    });
});
