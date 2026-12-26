<?php

declare(strict_types=1);

use App\Actions\Clinical\AutosaveClinicalEvolutionAction;
use App\Enums\ClinicRole;
use App\Enums\EncounterStatus;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\PayerContractTariff;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->doctor = User::factory()->create();
    $this->tenant->users()->attach($this->doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($this->tenant);
    app(TenantContext::class)->set($this->tenant);
    setPermissionsTeamId($this->tenant->id);
    $this->doctor->assignRole(ClinicRole::Medico->value);

    $this->contract = PayerContract::factory()->for($this->tenant)->create();
    $this->encounter = ClinicalEncounter::factory()->for($this->tenant)->create([
        'patient_id' => Patient::factory()->for($this->tenant)->create()->id,
        'professional_id' => Professional::factory()->for($this->tenant)->create(['user_id' => $this->doctor->id])->id,
        'payer_contract_id' => $this->contract->id,
        'status' => EncounterStatus::Open,
    ]);

    foreach (['890201' => '50000.00', '890301' => '77000.00'] as $code => $value) {
        ClinicalProcedure::factory()->for($this->tenant)->create([
            'encounter_id' => $this->encounter->id, 'cups_code' => $code, 'service_group_code' => '01', 'unit_value' => $value,
        ]);
        PayerContractTariff::query()->create([
            'tenant_id' => $this->tenant->id, 'payer_contract_id' => $this->contract->id, 'cups_code' => $code,
            'tariff_scheme' => 'propia', 'unit_value' => '50000.00', 'is_active' => true,
        ]);
    }
});

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

test('removing the contract makes the encounter private and drops only the contract tariffs', function (): void {
    $this->actingAs($this->doctor);

    Livewire::test('pages::hce.show', ['encounter' => $this->encounter])
        ->set('payer_contract_id', '')
        ->assertHasNoErrors();

    $fresh = $this->encounter->fresh(['procedures', 'patient']);
    expect($fresh->payer_contract_id)->toBeNull()
        ->and(RipsReference::userType($fresh))->toBe(RipsReference::USER_TYPE_PRIVATE)
        ->and($fresh->procedures->pluck('unit_value', 'cups_code')->all())->toBe(['890201' => null, '890301' => '77000.00']);

    Livewire::test('pages::hce.show', ['encounter' => $fresh])->assertSet('payer_contract_id', '');
});

test('changing the contract applies its tariffs', function (): void {
    $other = PayerContract::factory()->for($this->tenant)->create();
    PayerContractTariff::query()->create([
        'tenant_id' => $this->tenant->id, 'payer_contract_id' => $other->id, 'cups_code' => '890201',
        'tariff_scheme' => 'propia', 'unit_value' => '64000.00', 'is_active' => true,
    ]);
    $this->actingAs($this->doctor);

    Livewire::test('pages::hce.show', ['encounter' => $this->encounter])->set('payer_contract_id', (string) $other->id);

    expect($this->encounter->fresh()->payer_contract_id)->toBe($other->id)
        ->and($this->encounter->procedures()->where('cups_code', '890201')->value('unit_value'))->toEqual('64000.00');
});

test('saving without the contract field keeps it, and a contract from another clinic is rejected', function (): void {
    $foreign = PayerContract::factory()->create();
    $autosave = app(AutosaveClinicalEvolutionAction::class);

    $autosave->handle($this->encounter, ['subjective' => 'Sin cambios de pagador'], $this->doctor);
    expect($this->encounter->fresh()->payer_contract_id)->toBe($this->contract->id)
        ->and(fn () => $autosave->handle($this->encounter, ['payer_contract_id' => $foreign->id], $this->doctor))->toThrow(ValidationException::class);
});
