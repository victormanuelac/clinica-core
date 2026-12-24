<?php

declare(strict_types=1);

use App\Enums\ClinicRole;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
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

test('admin can manage catalog entries from UI and import official JSON catalogs via Artisan command', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-cat-admin']);
    $admin = User::factory()->create();
    $doctor = User::factory()->create();
    $tenant->users()->attach([$admin->id, $doctor->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $doctor): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $doctor->assignRole(ClinicRole::Medico->value);

        $this->actingAs($doctor);
        Livewire::test('pages::catalogs.index')
            ->set('entryType', 'cie11')
            ->set('newCode', 'BA99')
            ->set('newDescription', 'No autorizado')
            ->call('saveCatalogEntry')
            ->assertForbidden();

        $this->actingAs($admin);
        Livewire::test('pages::catalogs.index')
            ->set('entryType', 'cie11')
            ->set('newCode', 'BA99')
            ->set('newDescription', 'Trastorno cardiovascular de prueba')
            ->call('saveCatalogEntry')
            ->assertHasNoErrors();

        expect(DiagnosisCode::query()->where('code', 'BA99')->exists())->toBeTrue();
    });

    $tmpJson = sys_get_temp_dir().'/cups-import-test.json';
    file_put_contents($tmpJson, json_encode([
        ['code' => '903899', 'description' => 'Perfil tiroideo completo', 'group_code' => '02'],
    ], JSON_THROW_ON_ERROR));

    try {
        $exitCode = Artisan::call('clinica:import-catalogs', [
            'type' => 'cups',
            'file' => $tmpJson,
        ]);

        expect($exitCode)->toBe(0)
            ->and(CupsProcedure::query()->where('code', '903899')->exists())->toBeTrue();
    } finally {
        @unlink($tmpJson);
    }
});
