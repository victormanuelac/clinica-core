<?php

declare(strict_types=1);

use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

test('command palette searches current tenant patient by blind index and normative CIE/CUPS catalogs without cross-tenant leaks', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-cmd-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-cmd-b']);

    $doctorA = User::factory()->create();
    $tenantA->users()->attach($doctorA->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($doctorA, $tenantA): void {
        $doctorA->assignRole(ClinicRole::Medico->value);

        $specialistUser = User::factory()->create(['name' => 'Dr. Mateo Valencia']);
        $tenantA->users()->attach($specialistUser->id, ['is_active' => true]);
        Professional::factory()->visitingSpecialist()->for($tenantA)->create([
            'user_id' => $specialistUser->id,
            'specialty' => 'Ortopedia',
        ]);

        Patient::factory()->for($tenantA)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '79888777',
            'document_number_hash' => Patient::blindIndex($tenantA->id, ColombianDocumentType::Cc, '79888777'),
            'first_name_encrypted' => 'Lucía',
            'last_name_encrypted' => 'Méndez',
            'full_name_encrypted' => 'Lucía Méndez',
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($tenantB): void {
        Patient::factory()->for($tenantB)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '79888777',
            'document_number_hash' => Patient::blindIndex($tenantB->id, ColombianDocumentType::Cc, '79888777'),
            'first_name_encrypted' => 'Paciente Secreto',
            'last_name_encrypted' => 'Tenant B',
            'full_name_encrypted' => 'Paciente Secreto Tenant B',
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantA, function () use ($doctorA): void {
        $this->actingAs($doctorA);

        Livewire::test('command-palette')
            ->set('query', '79888777')
            ->assertSee('Lucía Méndez')
            ->assertDontSee('Paciente Secreto Tenant B')
            ->set('query', 'Lucía')
            ->assertSee('Lucía Méndez')
            ->set('query', 'Ortopedia')
            ->assertSee('Dr. Mateo Valencia')
            ->set('query', '890201')
            ->assertSee('Consulta de primera vez por medicina general')
            ->set('query', 'I10')
            ->assertSee('Hipertensión esencial');
    });
});
