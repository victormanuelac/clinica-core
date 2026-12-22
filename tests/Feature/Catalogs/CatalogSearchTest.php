<?php

declare(strict_types=1);

use App\Enums\ClinicRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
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
        ->assertSee('Catálogos CIE y CUPS');
});
