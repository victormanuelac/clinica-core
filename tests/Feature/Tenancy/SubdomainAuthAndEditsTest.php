<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\PaymentModality;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\PayerContract;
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

test('unknown subdomain returns 404 on login while registered subdomain renders login page', function (): void {
    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-san-gabriel',
        'name' => 'Clínica San Gabriel',
    ]);

    $this->get('http://no-existe.clinica.test/login')
        ->assertNotFound();

    $this->get('http://'.$tenant->subdomain.'.clinica.test/login')
        ->assertOk();
});

test('receptionist can edit an existing patient via Livewire MFC and audit log stays free of PHI', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-edit-pac']);
    $reception = User::factory()->create();
    $tenant->users()->attach($reception->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $tenant): void {
        $reception->assignRole(ClinicRole::Recepcion->value);
        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1020304050',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1020304050'),
            'first_name_encrypted' => 'Camila',
            'last_name_encrypted' => 'Pardo',
            'full_name_encrypted' => 'Camila Pardo',
            'allergies_encrypted' => null,
        ]);

        $this->actingAs($reception);

        Livewire::test('pages::patients.index')
            ->call('startEdit', $patient->id)
            ->assertSet('editingPatientId', $patient->id)
            ->assertSet('showCreateForm', true)
            ->set('first_name', 'Camila Andrea')
            ->set('allergies', 'AINEs')
            ->call('registerPatient')
            ->assertHasNoErrors();

        $patient->refresh();
        expect($patient->first_name_encrypted)->toBe('Camila Andrea')
            ->and($patient->full_name_encrypted)->toBe('Camila Andrea Pardo')
            ->and($patient->allergies_encrypted)->toBe('AINEs');

        $audit = AuditLog::query()
            ->where('auditable_type', Patient::class)
            ->where('auditable_id', $patient->id)
            ->where('action', AuditAction::Update)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata)->toBe(['patient_uuid' => $patient->uuid]);
    });
});

test('billing user can edit an existing CUCON payer contract via Livewire MFC', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-edit-cucon']);
    $billing = User::factory()->create();
    $tenant->users()->attach($billing->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($billing, $tenant): void {
        $billing->assignRole(ClinicRole::Facturador->value);
        $contract = PayerContract::factory()->for($tenant)->create([
            'payer_name' => 'Nueva EPS',
            'cucon_code' => 'CUCON-2026-ORIG',
            'payment_modality' => PaymentModality::Evento,
        ]);

        $this->actingAs($billing);

        Livewire::test('pages::contracts.index')
            ->call('startEdit', $contract->id)
            ->assertSet('editingId', $contract->id)
            ->assertSet('cucon_code', 'CUCON-2026-ORIG')
            ->set('payer_name', 'Nueva EPS Contributivo')
            ->set('payment_modality', PaymentModality::Capita->value)
            ->call('saveContract')
            ->assertHasNoErrors();

        $contract->refresh();
        expect($contract->payer_name)->toBe('Nueva EPS Contributivo')
            ->and($contract->payment_modality)->toBe(PaymentModality::Capita);
    });
});
