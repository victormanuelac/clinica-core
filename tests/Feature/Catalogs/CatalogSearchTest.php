<?php

declare(strict_types=1);

use App\Enums\ClinicRole;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('authenticated clinical user can search CIE-10, CIE-11, and CUPS catalogs', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-catalogos']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        $this->actingAs($doctor);

        Livewire::test('pages::catalogs.index')
            ->set('search', 'Hipertensión')
            ->assertSee('Hipertensión esencial (primaria)')
            ->assertSee('BA00')
            ->set('diagnosisSystem', 'cie11')
            ->assertSee('BA00')
            ->assertDontSee('Hipertensión esencial (primaria)')
            ->set('search', '890201')
            ->assertSee('Consulta de primera vez por medicina general');
    });

    $this->actingAs($doctor)
        ->get('http://ips-catalogos.clinica.test/catalogos')
        ->assertOk()
        ->assertSee('Catálogos CIE, CUPS y CUM');
});

test('clinical tenants cannot mutate global normative catalogs and CLI imports CUPS and medication catalogs', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-cat-admin']);
    $admin = User::factory()->create();
    $doctor = User::factory()->create();
    $tenant->users()->attach([$admin->id, $doctor->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $existingDiag = DiagnosisCode::query()->firstOrFail();

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $doctor, $existingDiag): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $doctor->assignRole(ClinicRole::Medico->value);

        $this->actingAs($doctor);
        Livewire::test('pages::catalogs.index')
            ->call('saveCatalogEntry')
            ->assertForbidden();

        // Incluso AdminIps en sede clínica tiene catálogos globales en solo lectura (administración exclusiva Landlord)
        $this->actingAs($admin);
        Livewire::test('pages::catalogs.index')
            ->call('saveCatalogEntry')
            ->assertForbidden();

        Livewire::test('pages::catalogs.index')
            ->call('toggleActive', 'diagnosis', $existingDiag->id)
            ->assertForbidden();

        expect($existingDiag->fresh()?->is_active)->toBeTrue();
    });

    $tmpCups = sys_get_temp_dir().'/cups-import-test.json';
    $tmpMed = sys_get_temp_dir().'/med-import-test.json';
    file_put_contents($tmpCups, json_encode([
        ['code' => '903899', 'description' => 'Perfil tiroideo completo', 'group_code' => '02'],
    ], JSON_THROW_ON_ERROR));
    file_put_contents($tmpMed, json_encode([
        ['cum_code' => '20099999-01', 'ium_code' => '1C99000101', 'dci_name' => 'Atorvastatina cálcica', 'concentration' => '20 mg', 'pharmaceutical_form' => 'Tableta', 'unit_measure' => 'TAB'],
    ], JSON_THROW_ON_ERROR));

    try {
        $cupsExit = Artisan::call('clinica:import-catalogs', [
            'type' => 'cups',
            'file' => $tmpCups,
        ]);
        $medExit = Artisan::call('clinica:import-catalogs', [
            'type' => 'medication',
            'file' => $tmpMed,
        ]);

        expect($cupsExit)->toBe(0)
            ->and($medExit)->toBe(0)
            ->and(CupsProcedure::query()->where('code', '903899')->exists())->toBeTrue()
            ->and(MedicationCode::query()->where('cum_code', '20099999-01')->exists())->toBeTrue();
    } finally {
        @unlink($tmpCups);
        @unlink($tmpMed);
    }
});
