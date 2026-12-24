<?php

declare(strict_types=1);

use App\Enums\LandlordAuditAction;
use App\Enums\LandlordRole;
use App\Models\DiagnosisCode;
use App\Models\LandlordAuditLog;
use App\Models\MedicationCode;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
    ]);
});

test('landlord catalogs UI imports CSV/JSON globally, health view aggregates zero PHI, and audit view exports CSV', function (): void {
    $superadmin = User::factory()->create(['name' => 'Operador Central']);
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $tenant = Tenant::factory()->create(['name' => 'Clínica Salud Global', 'subdomain' => 'saludglobal']);
    Patient::factory()->for($tenant)->create([
        'full_name_encrypted' => 'Paciente Confidencial Secreto',
    ]);

    $this->actingAs($superadmin);

    // 1. Importación CSV CIE-10 y JSON Medicamentos CUM desde /landlord/catalogos
    Livewire::test('pages::landlord.catalogs.index')
        ->set('importCatalog', 'cie10')
        ->set('importFormat', 'csv')
        ->set('importPayload', "code,description,chapter\nR51X,Cefalea tensional,Sistema nervioso")
        ->call('runImport')
        ->assertHasNoErrors();

    expect(DiagnosisCode::query()->where('code', 'R51X')->exists())->toBeTrue();

    Livewire::test('pages::landlord.catalogs.index')
        ->set('importCatalog', 'medication')
        ->set('importFormat', 'json')
        ->set('importPayload', json_encode([
            ['cum_code' => '19999888-01', 'dci_name' => 'Naproxeno', 'concentration' => '500 mg'],
        ], JSON_THROW_ON_ERROR))
        ->call('runImport')
        ->assertHasNoErrors();

    expect(MedicationCode::query()->where('cum_code', '19999888-01')->exists())->toBeTrue();

    // 2. /landlord/salud muestra la clínica con métricas agregadas y CERO PHI del paciente
    $this->get('http://clinica.test/landlord/salud')
        ->assertOk()
        ->assertSee('Clínica Salud Global')
        ->assertDontSee('Paciente Confidencial Secreto');

    // 3. /landlord/auditoria renderiza eventos y exporta CSV sin PHI
    expect(LandlordAuditLog::query()->where('action', LandlordAuditAction::CatalogImport->value)->count())->toBe(2);

    $this->get('http://clinica.test/landlord/auditoria')
        ->assertOk()
        ->assertSee('Bitácora inmutable Landlord')
        ->assertDontSee('Paciente Confidencial Secreto');

    Livewire::test('pages::landlord.audit.index')
        ->call('exportCsv')
        ->assertFileDownloaded();
});
