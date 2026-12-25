<?php

declare(strict_types=1);

use App\Actions\Clinical\CloseClinicalEncounterAction;
use App\Actions\Landlord\ReconcileFluviaSaasInvoicesAction;
use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Actions\Rips\IssueHealthInvoiceAction;
use App\Actions\Rips\QueueRipsForMuvAction;
use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Enums\ClinicRole;
use App\Enums\EncounterStatus;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Enums\SaasInvoiceStatus;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\HealthInvoice;
use App\Models\LandlordBillingConnection;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * @return array{tenant: Tenant, doctor: User, otherDoctor: User, admin: User, encounter: ClinicalEncounter}
 */
function integrityFixture(?string $unitValue = '50000.00'): array
{
    Storage::fake('local');

    $tenant = Tenant::factory()->create(['reps_code' => '766220123401']);
    [$doctor, $otherDoctor, $admin] = User::factory()->count(3)->create()->all();
    $tenant->users()->attach([$doctor->id, $otherDoctor->id, $admin->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->set($tenant);
    setPermissionsTeamId($tenant->id);
    $doctor->assignRole(ClinicRole::Medico->value);
    $otherDoctor->assignRole(ClinicRole::Medico->value);
    $admin->assignRole(ClinicRole::AdminIps->value);

    Professional::factory()->for($tenant)->create(['user_id' => $otherDoctor->id]);

    $encounter = ClinicalEncounter::factory()->for($tenant)->create([
        'patient_id' => Patient::factory()->for($tenant)->create()->id,
        'professional_id' => Professional::factory()->for($tenant)->create(['user_id' => $doctor->id])->id,
        'appointment_id' => null,
        'payer_contract_id' => PayerContract::factory()->for($tenant)->create(['cucon_code' => 'CUCON-SIIFA-2026-00948'])->id,
        'status' => EncounterStatus::Open,
    ]);
    ClinicalEvolution::factory()->for($tenant)->create([
        'encounter_id' => $encounter->id,
        'subjective_encrypted' => 'Control general',
        'is_locked' => false,
    ]);
    ClinicalDiagnosis::factory()->for($tenant)->create(['encounter_id' => $encounter->id]);
    ClinicalProcedure::factory()->for($tenant)->create([
        'encounter_id' => $encounter->id,
        'cups_code' => '890201',
        'service_group_code' => '01',
        'quantity' => 1,
        'unit_value' => $unitValue,
    ]);

    return compact('tenant', 'doctor', 'otherDoctor', 'admin', 'encounter');
}

test('an invoice is never issued with an invented amount', function (): void {
    ['doctor' => $doctor, 'admin' => $admin, 'encounter' => $encounter] = integrityFixture(unitValue: null);
    $closed = app(CloseClinicalEncounterAction::class)->handle($encounter, $doctor);

    expect(fn () => app(IssueHealthInvoiceAction::class)->handle($closed, $admin))->toThrow(ValidationException::class)
        ->and(fn () => app(IssueHealthInvoiceAction::class)->handle($closed, $admin, 0.0))->toThrow(ValidationException::class)
        ->and(HealthInvoice::query()->count())->toBe(0);

    // El facturador puede indicar el valor real, porque la HCE firmada ya no admite edición.
    Livewire::actingAs($admin)->test('pages::rips.index')
        ->set('encounter_id', (string) $closed->id)
        ->set('operation_type', RipsOperationType::FevRips->value)
        ->call('generatePrevalidation')
        ->assertHasErrors('invoice_subtotal')
        ->set('invoice_subtotal', '64000')
        ->call('generatePrevalidation')
        ->assertHasNoErrors();

    expect(HealthInvoice::query()->sole()->total_amount)->toBe('64000.00');
});

test('an open encounter cannot be invoiced', function (): void {
    ['admin' => $admin, 'encounter' => $encounter] = integrityFixture();

    expect(fn () => app(IssueHealthInvoiceAction::class)->handle($encounter, $admin))->toThrow(ValidationException::class)
        ->and(HealthInvoice::query()->count())->toBe(0);
});

test('invoicing supersedes the automatic draft so the encounter is reported to MUV only once', function (): void {
    ['doctor' => $doctor, 'admin' => $admin, 'encounter' => $encounter] = integrityFixture();
    $closed = app(CloseClinicalEncounterAction::class)->handle($encounter, $doctor);
    $draft = RipsTransmission::query()->sole();

    expect($draft->operation_type)->toBe(RipsOperationType::RipsSinFactura)
        ->and($draft->muv_status)->toBe(MuvStatus::Prevalidated);

    // Antes de facturar, el envío masivo no reporta el borrador automático.
    $page = Livewire::actingAs($admin)->test('pages::rips.index')->call('queuePendingPrevalidated');
    expect($draft->fresh()?->muv_status)->toBe(MuvStatus::Prevalidated);

    $page->set('encounter_id', (string) $closed->id)
        ->set('operation_type', RipsOperationType::FevRips->value)
        ->call('generatePrevalidation')
        ->assertHasNoErrors()
        ->call('queuePendingPrevalidated')
        ->assertSee('Reemplazado por FEV');

    expect($draft->fresh()?->muv_status)->toBe(MuvStatus::Superseded)
        ->and(RipsTransmission::query()->where('muv_status', MuvStatus::Validated)->sole()->operation_type)->toBe(RipsOperationType::FevRips)
        ->and(fn () => app(QueueRipsForMuvAction::class)->handle($draft->refresh(), $admin))->toThrow(ValidationException::class);
});

test('an encounter already reported without invoice cannot be invoiced or reported again', function (): void {
    ['doctor' => $doctor, 'admin' => $admin, 'encounter' => $encounter] = integrityFixture();
    $closed = app(CloseClinicalEncounterAction::class)->handle($encounter, $doctor);
    $reported = app(QueueRipsForMuvAction::class)->handle(RipsTransmission::query()->sole(), $admin);

    expect($reported->muv_status)->toBe(MuvStatus::Validated)
        ->and(fn () => app(IssueHealthInvoiceAction::class)->handle($closed, $admin))->toThrow(ValidationException::class)
        ->and(fn () => app(GenerateAndPrevalidateRipsAction::class)->handle($closed, RipsOperationType::FevRips, $admin))->toThrow(ValidationException::class)
        ->and(HealthInvoice::query()->count())->toBe(0);
});

test('only the responsible professional can edit and sign an encounter', function (): void {
    ['doctor' => $doctor, 'otherDoctor' => $otherDoctor, 'admin' => $admin, 'encounter' => $encounter] = integrityFixture();

    foreach ([$otherDoctor, $admin] as $intruder) {
        expect($intruder->can('view', $encounter))->toBeTrue()
            ->and($intruder->can('update', $encounter))->toBeFalse()
            ->and($intruder->can('sign', $encounter))->toBeFalse()
            ->and(fn () => app(CloseClinicalEncounterAction::class)->handle($encounter, $intruder))->toThrow(AuthorizationException::class);

        Livewire::actingAs($intruder)->test('pages::hce.show', ['encounter' => $encounter])
            ->assertSee('Solo lectura')
            ->assertDontSee('Firmar y cerrar')
            ->assertDontSeeHtml('wire:poll')
            ->call('closeAndSign')
            ->assertForbidden();
    }

    Livewire::actingAs($doctor)->test('pages::hce.show', ['encounter' => $encounter->fresh()])
        ->assertDontSee('Solo lectura')
        ->assertSeeHtml('wire:poll')
        ->call('closeAndSign')
        ->assertHasNoErrors();

    expect($encounter->fresh()?->closed_by_user_id)->toBe($doctor->id);
});

test('Fluvia SaaS partial payments are cumulative in reconciliation and webhooks', function (): void {
    LandlordBillingConnection::query()->create([
        'provider' => 'fluvia_saas',
        'base_url' => 'https://operador.fluvia.test',
        'tenant_host' => 'operador.fluvia.test',
        'api_token_encrypted' => 'token',
        'webhook_secret_encrypted' => 'whsec',
        'is_active' => true,
    ]);
    $invoice = SaasInvoice::factory()->create([
        'fluvia_invoice_id' => 'FLV-1',
        'total_cop' => '1000.00',
        'paid_cop' => '400.00',
        'status' => SaasInvoiceStatus::PartiallyPaid,
    ]);

    $this->mock(FluviaSaasBillingClientInterface::class)
        ->shouldReceive('fetchInvoiceStatus')
        ->andReturn(['status' => 'issued', 'paid_amount' => 600.0, 'payment_reference' => 'P-2', 'pdf_url' => null]);

    app(ReconcileFluviaSaasInvoicesAction::class)->handle();

    expect($invoice->fresh()?->paid_cop)->toBe('600.00')
        ->and($invoice->fresh()?->status)->toBe(SaasInvoiceStatus::PartiallyPaid);

    $sendWebhook = function (string $eventId, float $cumulativePaid): void {
        $body = json_encode([
            'event_id' => $eventId,
            'event' => 'cartera.abono_registrado',
            'fluvia_invoice_id' => 'FLV-1',
            'paid_amount' => $cumulativePaid,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->getTimestamp();

        $this->call('POST', 'http://localhost/api/webhooks/fluvia-saas', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FLUVIA_TIMESTAMP' => $timestamp,
            'HTTP_X_FLUVIA_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, 'whsec'),
        ], content: $body)->assertSuccessful();
    };

    $sendWebhook('evt-1', 700.0);
    expect($invoice->fresh()?->paid_cop)->toBe('700.00');

    // Un evento atrasado no reduce lo ya registrado.
    $sendWebhook('evt-0', 600.0);
    expect($invoice->fresh()?->paid_cop)->toBe('700.00')
        ->and($invoice->fresh()?->status)->toBe(SaasInvoiceStatus::PartiallyPaid);

    $sendWebhook('evt-2', 1000.0);
    expect($invoice->fresh()?->status)->toBe(SaasInvoiceStatus::Paid);
});
