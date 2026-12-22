<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('receptionist can scan Colombian ID, register encrypted patient with Ley 1581 consent, and search via blind index', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-pacientes']);
    $reception = User::factory()->create();
    $tenant->users()->attach($reception->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $tenant): void {
        $reception->assignRole(ClinicRole::Recepcion->value);
        $this->actingAs($reception);

        Livewire::test('pages::patients.index')
            ->set('scanPayload', 'CC|1098765432|GOMEZ|LOPEZ|MARIA|FERNANDA|1990-05-14|F')
            ->call('interpretScan')
            ->assertSet('showCreateForm', true)
            ->assertSet('document_number', '1098765432')
            ->assertSet('first_name', 'Maria Fernanda')
            ->assertSet('last_name', 'Gomez Lopez')
            ->assertSet('birth_date', '1990-05-14')
            ->set('phone', '3105550199')
            ->set('allergies', 'Penicilina')
            ->set('habeas_data_accepted', true)
            ->call('registerPatient')
            ->assertHasNoErrors();

        $patient = Patient::query()->first();
        expect($patient)->not->toBeNull()
            ->and($patient->document_number_encrypted)->toBe('1098765432')
            ->and($patient->full_name_encrypted)->toBe('Maria Fernanda Gomez Lopez')
            ->and($patient->habeas_data_accepted_at)->not->toBeNull();

        // Verificar cifrado real en almacenamiento (PHI no legible en texto plano en BD)
        $rawRow = DB::table('patients')->where('id', $patient->id)->first();
        expect($rawRow->document_number_encrypted)->not->toBe('1098765432')
            ->and($rawRow->full_name_encrypted)->not->toContain('Maria')
            ->and($rawRow->allergies_encrypted)->not->toBe('Penicilina');

        // Verificar búsqueda por documento usando índice ciego
        Livewire::test('pages::patients.index')
            ->set('searchDocument', '1098765432')
            ->assertSee('Maria Fernanda Gomez Lopez')
            ->assertSee('Alergia registrada');

        // Verificar bitácora sin PHI
        $audit = AuditLog::query()
            ->where('auditable_type', Patient::class)
            ->where('action', AuditAction::Create)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->tenant_id)->toBe($tenant->id)
            ->and($audit->metadata)->toBe(['patient_uuid' => $patient->uuid]);
    });
});

test('patient registration enforces Ley 1581 consent and blocks duplicate document in same tenant', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-dup']);
    $reception = User::factory()->create();
    $tenant->users()->attach($reception->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception): void {
        $reception->assignRole(ClinicRole::Recepcion->value);
        $this->actingAs($reception);

        Livewire::test('pages::patients.index')
            ->set('document_type', 'CC')
            ->set('document_number', '1020304050')
            ->set('first_name', 'Carlos')
            ->set('last_name', 'Ruiz')
            ->set('birth_date', '1988-03-10')
            ->set('biological_sex', 'M')
            ->set('habeas_data_accepted', false)
            ->call('registerPatient')
            ->assertHasErrors(['habeas_data_accepted']);

        Livewire::test('pages::patients.index')
            ->set('document_type', 'CC')
            ->set('document_number', '1020304050')
            ->set('first_name', 'Carlos')
            ->set('last_name', 'Ruiz')
            ->set('birth_date', '1988-03-10')
            ->set('biological_sex', 'M')
            ->set('habeas_data_accepted', true)
            ->call('registerPatient')
            ->assertHasNoErrors();

        Livewire::test('pages::patients.index')
            ->set('document_type', 'CC')
            ->set('document_number', '1020304050')
            ->set('first_name', 'Carlos')
            ->set('last_name', 'Ruiz')
            ->set('birth_date', '1988-03-10')
            ->set('biological_sex', 'M')
            ->set('habeas_data_accepted', true)
            ->call('registerPatient')
            ->assertHasErrors(['document_number']);
    });
});

test('auditor cannot create patients and tenant A user cannot access tenant B patients', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-pat-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-pat-b']);

    $auditor = User::factory()->create();
    $tenantA->users()->attach($auditor->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    Patient::factory()->create([
        'tenant_id' => $tenantB->id,
        'full_name_encrypted' => 'Paciente Secreto Sede B',
    ]);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($auditor): void {
        $auditor->assignRole(ClinicRole::Auditor->value);
        $this->actingAs($auditor);

        Livewire::test('pages::patients.index')
            ->assertOk()
            ->assertDontSee('Paciente Secreto Sede B')
            ->call('registerPatient')
            ->assertForbidden();
    });

    $this->actingAs($auditor)
        ->get('http://ips-pat-b.clinica.test/pacientes')
        ->assertForbidden();

    $this->actingAs($auditor)
        ->get('http://no-registrada.clinica.test/pacientes')
        ->assertNotFound();
});
