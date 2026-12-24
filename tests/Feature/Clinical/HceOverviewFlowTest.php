<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Models\AuditLog;
use App\Models\ClinicalAddendum;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ConsultingRoom;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('opening HCE from index links to patient overview with all visits and no forms until clicking Nueva consulta', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-hce-ov']);
    $doctorUser = User::factory()->create(['name' => 'Dr. Andrés Molina']);
    $tenant->users()->attach($doctorUser->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctorUser, $tenant): void {
        $doctorUser->assignRole(ClinicRole::Medico->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctorUser->id,
            'specialty' => 'Medicina Interna',
        ]);

        $room = ConsultingRoom::factory()->for($tenant)->create([
            'code' => 'CONS-105',
            'name' => 'Consultorio 105',
        ]);
        $room->professionals()->attach($professional->id, ['tenant_id' => $tenant->id, 'is_primary' => true]);

        $patient = Patient::factory()->for($tenant)->create([
            'full_name_encrypted' => 'Valeria Cardona Ruiz',
            'allergies_encrypted' => 'Dipirona',
        ]);

        $closedEncounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'encounter_number' => 'HCE-2026-0001',
            'status' => EncounterStatus::ClosedSigned,
            'opened_at' => now()->subDays(5),
            'closed_at' => now()->subDays(5)->addMinutes(25),
        ]);

        $closedEvolution = ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $closedEncounter->id,
            'chief_complaint_encrypted' => 'Cefalea tensional crónica',
            'personal_history_encrypted' => 'Migraña desde 2020',
            'active_medications_encrypted' => 'Propranolol 40 mg/día',
            'analysis_encrypted' => 'Evolución estable sin signos de alarma',
        ]);

        ClinicalAddendum::factory()->for($tenant)->create([
            'evolution_id' => $closedEvolution->id,
            'encounter_id' => $closedEncounter->id,
            'author_user_id' => $doctorUser->id,
            'reason' => 'Aclaración de seguimiento',
            'addendum_text_encrypted' => 'Control ambulatorio confirmado sin signos de alarma.',
        ]);

        $openEncounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'encounter_number' => 'HCE-2026-0002',
            'status' => EncounterStatus::Open,
            'opened_at' => now()->subHour(),
        ]);

        $this->actingAs($doctorUser);

        // /hce enlaza Abrir HCE hacia hce.overview
        Livewire::test('pages::hce.index')
            ->assertSee(route('hce.overview', ['patient' => $patient]))
            ->assertSee('Abrir HCE');

        // Vista general muestra todas las visitas, addenda y enlace PDF summary válido, SIN formulario activo al entrar
        Livewire::test('pages::hce.overview', ['patient' => $patient])
            ->assertSee('Valeria Cardona Ruiz')
            ->assertSee('Dipirona')
            ->assertSee('Migraña desde 2020')
            ->assertSee('Propranolol 40 mg/día')
            ->assertSee('HCE-2026-0001')
            ->assertSee('Cefalea tensional crónica')
            ->assertSee('Aclaración de seguimiento')
            ->assertSee('Control ambulatorio confirmado sin signos de alarma.')
            ->assertSee(route('clinical-documents.download', ['encounter' => $closedEncounter, 'type' => 'summary']))
            ->assertSee('HCE-2026-0002')
            ->assertSet('showConsultationForm', false)
            ->assertDontSee('Abrir nueva consulta clínica')
            // Al hacer clic en "Nueva consulta", se habilita el formulario
            ->call('toggleNewConsultationForm')
            ->assertSet('showConsultationForm', true)
            ->assertSee('Abrir nueva consulta clínica')
            ->set('encounter_type', EncounterType::Outpatient->value)
            ->set('location_unit', 'Consultorio 105')
            ->call('startNewConsultation')
            ->assertHasNoErrors();

        expect(ClinicalEncounter::query()->where('patient_id', $patient->id)->count())->toBe(3);

        $audit = AuditLog::query()
            ->where('auditable_type', Patient::class)
            ->where('auditable_id', $patient->id)
            ->where('action', AuditAction::View)
            ->first();

        expect($audit)->not->toBeNull();
    });

    $this->actingAs($doctorUser)
        ->get('http://ips-hce-ov.clinica.test/hce')
        ->assertOk();
});

test('hce overview enforces rbac for auditor and strict cross-tenant isolation', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-ov-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-ov-b']);

    $auditorA = User::factory()->create();
    $doctorB = User::factory()->create();

    $tenantA->users()->attach($auditorA->id, ['is_active' => true]);
    $tenantB->users()->attach($doctorB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    $patientA = app(TenantContext::class)->runForTenant($tenantA, function () use ($auditorA, $tenantA): Patient {
        $auditorA->assignRole(ClinicRole::Auditor->value);

        return Patient::factory()->for($tenantA)->create();
    });

    app(TenantContext::class)->runForTenant($tenantA, function () use ($auditorA, $patientA): void {
        $this->actingAs($auditorA);

        Livewire::test('pages::hce.overview', ['patient' => $patientA])
            ->assertOk()
            ->call('toggleNewConsultationForm')
            ->assertForbidden();
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($doctorB, $patientA): void {
        $doctorB->assignRole(ClinicRole::Medico->value);
        $this->actingAs($doctorB);

        $this->get('http://ips-ov-b.clinica.test/hce/paciente/'.$patientA->uuid)
            ->assertNotFound();
    });
});
