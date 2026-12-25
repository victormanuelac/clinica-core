<?php

declare(strict_types=1);

use App\Actions\Clinical\AutosaveClinicalEvolutionAction;
use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Actions\Rips\IssueHealthInvoiceAction;
use App\Enums\AffiliationRegime;
use App\Enums\ClinicRole;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\EncounterStatus;
use App\Enums\MuvStatus;
use App\Enums\PaymentModality;
use App\Enums\RipsOperationType;
use App\Models\Appointment;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Rips\HttpMuvClient;
use App\Services\Rips\Rips2026JsonSerializer;
use App\Services\Rips\RipsPreValidator;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('local');

    $this->tenant = Tenant::factory()->create(['nit' => '901234567-8', 'reps_code' => '766220123401']);
    $this->actor = User::factory()->create();
    app(TenantContext::class)->set($this->tenant);
});

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

/**
 * @param  array<string, mixed>  $encounterData
 * @param  list<array<string, mixed>>  $procedures
 * @param  list<array<string, mixed>>  $prescriptions
 */
function ripsEncounter(Tenant $tenant, array $encounterData = [], array $procedures = [[]], array $prescriptions = [], string $copay = '0.00'): ClinicalEncounter
{
    $patient = Patient::factory()->for($tenant)->create(['affiliation_regime' => AffiliationRegime::Contributivo]);
    $professional = Professional::factory()->for($tenant)->create(['document_type' => 'CC', 'document_number' => '1144000111']);
    $appointment = Appointment::factory()->for($tenant)->create([
        'patient_id' => $patient->id,
        'professional_id' => $professional->id,
        'copay_amount' => $copay,
    ]);

    $encounter = ClinicalEncounter::factory()->for($tenant)->create([
        'patient_id' => $patient->id,
        'professional_id' => $professional->id,
        'appointment_id' => $appointment->id,
        'payer_contract_id' => null,
        'status' => EncounterStatus::Open,
        'opened_at' => now()->subHour(),
        ...$encounterData,
    ]);

    ClinicalEvolution::factory()->for($tenant)->create(['encounter_id' => $encounter->id, 'prescriptions_encrypted' => $prescriptions]);
    ClinicalDiagnosis::factory()->for($tenant)->create([
        'encounter_id' => $encounter->id,
        'diagnosis_role' => DiagnosisRole::Principal,
        'system' => DiagnosisSystem::Cie10,
        'code' => 'I10X',
    ]);

    foreach ($procedures as $procedure) {
        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_procedure_id' => null,
            'cups_code' => '890201',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '80000.00',
            ...$procedure,
        ]);
    }

    return $encounter->refresh();
}

/**
 * @return array<string, mixed>
 */
function ripsPayload(Tenant $tenant, ClinicalEncounter $encounter, RipsOperationType $type = RipsOperationType::FevRips): array
{
    return app(Rips2026JsonSerializer::class)->serialize($tenant, $encounter->fresh(), $type, noteNumber: 'N-1');
}

function closeRipsEncounter(ClinicalEncounter $encounter): ClinicalEncounter
{
    $encounter->update(['status' => EncounterStatus::ClosedSigned, 'closed_at' => now()]);

    return $encounter->refresh();
}

test('each JSON section carries exactly the official fields in the official order', function (): void {
    $encounter = ripsEncounter($this->tenant, procedures: [
        [],
        ['cups_code' => '895100', 'service_group_code' => '02', 'service_code' => '706'],
        ['cups_code' => 'INS-01', 'service_group_code' => 'OS01'],
    ], prescriptions: [['medication' => 'Losartán', 'cum_code' => '19934561-01', 'unit_measure' => 'TAB', 'quantity' => 30, 'treatment_days' => 30, 'unit_value' => '100.00']]);

    $payload = ripsPayload($this->tenant, $encounter);
    $user = $payload['usuarios'][0];
    $payment = ['conceptoRecaudo', 'valorPagoModerador', 'numFEVPagoModerador', 'codigoVIDA', 'consecutivo'];

    expect(array_keys($payload))->toBe(['numDocumentoIdObligado', 'numFactura', 'tipoNota', 'numNota', 'usuarios'])
        ->and(array_keys($user))->toBe([
            'tipoDocumentoIdentificacion', 'numDocumentoIdentificacion', 'tipoUsuario', 'fechaNacimiento', 'codSexo', 'codPaisResidencia',
            'codMunicipioResidencia', 'codZonaTerritorialResidencia', 'incapacidad', 'consecutivo', 'codPaisOrigen', 'registroSIRAS', 'servicios',
        ])
        ->and(array_keys($user['servicios']['consultas'][0]))->toBe([
            'codPrestador', 'fechaInicioAtencion', 'numAutorizacion', 'codConsulta', 'modalidadGrupoServicioTecSal', 'grupoServicios', 'codServicio',
            'finalidadTecnologiaSalud', 'causaMotivoAtencion', 'codDiagnosticoPrincipal', 'codDiagnosticoPrincipalCIE11', 'nomCodDiagnosticoPrincipalCIE11',
            'codDiagnosticoRelacionado1', 'codDiagnosticoRelacionado1CIE11', 'nomCodDiagnosticoRelacionado1CIE11',
            'codDiagnosticoRelacionado2', 'codDiagnosticoRelacionado2CIE11', 'nomCodDiagnosticoRelacionado2CIE11',
            'codDiagnosticoRelacionado3', 'codDiagnosticoRelacionado3CIE11', 'nomCodDiagnosticoRelacionado3CIE11',
            'tipoDiagnosticoPrincipal', 'tipoDocumentoIdentificacion', 'numDocumentoIdentificacion', 'vrServicio', ...$payment,
        ])
        ->and($user['servicios']['procedimientos'][0])->toHaveKeys(['idMIPRES', 'viaIngresoServicioSalud', 'codComplicacion', 'nomCodComplicacionCIE11'])
        ->and($user['servicios']['medicamentos'][0])->not->toHaveKey('numAutorizacion')
        ->and($user['servicios']['medicamentos'][0]['unidadMinDispensa'])->toBe(66)
        ->and($user['servicios']['medicamentos'][0]['vrServicio'])->toBe(3000)
        ->and($user['servicios']['medicamentos'][0]['numDocumentoIdentificacion'])->toBe('1144000111')
        ->and($user['servicios']['otrosServicios'][0]['tipoOS'])->toBe('01')
        ->and($user['codZonaTerritorialResidencia'])->toBe('02')
        ->and($user['codPaisOrigen'])->toBe('170')
        ->and($user['servicios']['consultas'][0]['codServicio'])->toBe(328);
});

test('user type follows the payer of the encounter and can be set explicitly', function (): void {
    $contract = PayerContract::factory()->for($this->tenant)->create(['payment_modality' => PaymentModality::Evento]);
    $private = ripsEncounter($this->tenant);
    $insured = ripsEncounter($this->tenant, ['payer_contract_id' => $contract->id]);
    $soat = ripsEncounter($this->tenant, ['user_type_code' => '10', 'siras_registration_number' => 'SIRAS-1']);

    expect(ripsPayload($this->tenant, $private)['usuarios'][0]['tipoUsuario'])->toBe('12')
        ->and(ripsPayload($this->tenant, $insured)['usuarios'][0]['tipoUsuario'])->toBe('01')
        ->and(ripsPayload($this->tenant, $soat)['usuarios'][0]['tipoUsuario'])->toBe('10')
        ->and(ripsPayload($this->tenant, $soat)['usuarios'][0]['registroSIRAS'])->toBe('SIRAS-1');
});

test('surgical procedures go to procedimientos and are never dropped into otrosServicios', function (): void {
    $encounter = ripsEncounter($this->tenant, procedures: [['cups_code' => '861101', 'service_group_code' => '04', 'service_code' => '203']]);
    $services = ripsPayload($this->tenant, $encounter)['usuarios'][0]['servicios'];

    expect($services['procedimientos'])->toHaveCount(1)
        ->and($services['procedimientos'][0]['viaIngresoServicioSalud'])->toBe('01')
        ->and($services['consultas'])->toBe([])
        ->and($services['otrosServicios'])->toBe([]);
});

test('a private patient without contract is invoiced and prevalidated, and the money collected is not a copay', function (): void {
    $encounter = closeRipsEncounter(ripsEncounter($this->tenant, copay: '80000.00'));
    $invoice = app(IssueHealthInvoiceAction::class)->handle($encounter, $this->actor);
    $transmission = app(GenerateAndPrevalidateRipsAction::class)->handle($encounter, RipsOperationType::FevRips, $this->actor, $invoice);

    expect($invoice->copay_amount)->toBe('0.00')
        ->and($invoice->paid_amount)->toBe('80000.00')
        ->and($transmission->validationErrors->pluck('rule_code')->all())->toBe([])
        ->and($transmission->muv_status)->toBe(MuvStatus::Prevalidated);
});

test('a manual invoice value reaches the lines without tariff so RIPS and invoice match', function (): void {
    $encounter = closeRipsEncounter(ripsEncounter($this->tenant, procedures: [
        ['unit_value' => '80000.00'],
        ['cups_code' => '895100', 'service_group_code' => '02', 'service_code' => '706', 'unit_value' => null, 'quantity' => 2],
    ]));

    expect(fn () => app(IssueHealthInvoiceAction::class)->handle($encounter, $this->actor))->toThrow(ValidationException::class)
        ->and(fn () => app(IssueHealthInvoiceAction::class)->handle($encounter, $this->actor, 80000.0))->toThrow(ValidationException::class);

    $invoice = app(IssueHealthInvoiceAction::class)->handle($encounter, $this->actor, 120001.0);
    $services = app(Rips2026JsonSerializer::class)->serialize($this->tenant, $encounter, RipsOperationType::FevRips, $invoice)['usuarios'][0]['servicios'];

    expect($services['consultas'][0]['vrServicio'])->toBe(80000)
        ->and(array_column($services['procedimientos'], 'vrServicio'))->toBe([20001, 20000]);
});

test('invoice and RIPS totals must match', function (): void {
    $encounter = closeRipsEncounter(ripsEncounter($this->tenant));
    $invoice = app(IssueHealthInvoiceAction::class)->handle($encounter, $this->actor);
    $payload = app(Rips2026JsonSerializer::class)->serialize($this->tenant, $encounter, RipsOperationType::FevRips, $invoice);
    $payload['usuarios'][0]['servicios']['consultas'][0]['vrServicio'] = 79000;

    $codes = array_column(app(RipsPreValidator::class)->validate($payload, $this->tenant, $encounter, RipsOperationType::FevRips, $invoice), 'rule_code');

    expect($codes)->toContain('RVG08');
});

test('RIPS without invoice uses RS, its own consecutive and zero values', function (): void {
    $generator = app(GenerateAndPrevalidateRipsAction::class);
    $first = $generator->handle(ripsEncounter($this->tenant), RipsOperationType::RipsSinFactura, $this->actor);
    $second = $generator->handle(ripsEncounter($this->tenant), RipsOperationType::RipsSinFactura, $this->actor);

    expect(RipsOperationType::RipsSinFactura->tipoNotaCode())->toBe('RS')
        ->and(RipsOperationType::NotaAjuste->tipoNotaCode())->toBe('NA')
        ->and([$first->note_number, $second->note_number])->toBe(['RSF-00001', 'RSF-00002'])
        ->and($first->muv_status)->toBe(MuvStatus::Prevalidated);
});

test('missing mandatory data is reported and never invented', function (): void {
    $encounter = ripsEncounter($this->tenant);
    $encounter->professional?->update(['document_number' => null, 'service_code' => null]);
    $encounter->patient?->update(['municipality_code' => null]);
    $payload = ripsPayload($this->tenant, $encounter);

    $fields = array_column(
        app(RipsPreValidator::class)->validate($payload, $this->tenant, $encounter->fresh(), RipsOperationType::FevRips),
        'field_path',
    );

    expect($fields)->toContain('usuarios[0].codMunicipioResidencia')
        ->toContain('usuarios[0].servicios.consultas[0].numDocumentoIdentificacion')
        ->toContain('usuarios[0].servicios.consultas[0].codServicio');
});

test('a notification is stored as warning and does not block the package', function (): void {
    $encounter = ripsEncounter($this->tenant, ['attention_purpose_code' => '23', 'external_cause_code' => '38']);
    $transmission = app(GenerateAndPrevalidateRipsAction::class)->handle($encounter, RipsOperationType::RipsSinFactura, $this->actor);

    expect($transmission->validationErrors->pluck('severity.value', 'rule_code')->all())->toBe(['RVC070' => 'warning'])
        ->and($transmission->muv_status)->toBe(MuvStatus::Prevalidated);
});

test('MUV results keep the RECHAZO or NOTIFICACION class', function (): void {
    config(['services.muv.base_url' => 'https://muv.test', 'services.muv.mode' => 'gateway', 'services.muv.token' => 't']);
    Http::fake(['https://muv.test/*' => Http::response(['ResultState' => false, 'ResultadosValidacion' => [
        ['Clase' => 'RECHAZADO', 'Codigo' => 'RVC034', 'Descripcion' => 'x', 'PathFuente' => 'a'],
        ['Clase' => 'NOTIFICACION', 'Codigo' => 'RVC059', 'Descripcion' => 'y', 'PathFuente' => 'b'],
    ]])]);

    $result = app(HttpMuvClient::class)->submitPackage($this->tenant, RipsTransmission::factory()->for($this->tenant)->create(), '{}');

    expect(array_column($result->errors, 'severity', 'rule_code'))->toBe(['RVC034' => 'error', 'RVC059' => 'warning']);
});

test('the clinical record only accepts official codes and derives the dispensed amount', function (): void {
    $encounter = ripsEncounter($this->tenant);
    $autosave = app(AutosaveClinicalEvolutionAction::class);
    $rx = ['medication' => 'Losartán', 'dosage' => '1', 'frequency' => 'c/12h', 'duration' => '30 días', 'quantity' => 60];

    expect(fn () => $autosave->handle($encounter, ['attention_purpose_code' => '10'], $this->actor))->toThrow(ValidationException::class);

    $autosave->handle($encounter, ['prescriptions' => [[...$rx, 'unit_value' => '250.50']], 'disability_issued' => true], $this->actor);
    expect($encounter->fresh()->dispensing_amount)->toBe('15030.00')
        ->and($encounter->fresh()->disability_issued)->toBeTrue();

    $autosave->handle($encounter, ['prescriptions' => [$rx]], $this->actor);
    expect($encounter->fresh()->dispensing_amount)->toBe('0.00');
});

test('the migration remaps old codes once, only on open encounters, and swaps zones', function (): void {
    $open = collect(['10' => '25', '11' => '27', '15' => '12', '44' => '11'])
        ->map(fn (string $to, int $from): ClinicalEncounter => ripsEncounter($this->tenant, ['attention_purpose_code' => (string) $from, 'external_cause_code' => '22']));
    $closed = closeRipsEncounter(ripsEncounter($this->tenant, ['attention_purpose_code' => '10', 'external_cause_code' => '22']));
    DB::table('patients')->update(['zone_code' => '01']);

    $migration = require database_path('migrations/2026_12_25_200001_align_rips_fields_with_official_tables.php');
    $migration->down();
    $migration->up();

    expect($open->map(fn (ClinicalEncounter $encounter): string => (string) $encounter->fresh()?->attention_purpose_code)->all())
        ->toBe(['10' => '25', '11' => '27', '15' => '12', '44' => '11'])
        ->and($open->first()->fresh()->external_cause_code)->toBe('23')
        ->and($closed->fresh()->attention_purpose_code)->toBe('10')
        ->and(DB::table('patients')->distinct()->pluck('zone_code')->all())->toBe(['01']);
});

test('the forms capture the data required by RIPS', function (): void {
    (new RolesAndPermissionsSeeder)->seedForTenant($this->tenant);
    $this->tenant->users()->attach($this->actor->id, ['is_active' => true]);
    setPermissionsTeamId($this->tenant->id);
    $this->actor->assignRole(ClinicRole::AdminIps->value);
    $this->actingAs($this->actor);

    $professional = Professional::factory()->for($this->tenant)->create(['document_number' => null, 'service_code' => null]);
    Livewire::test('pages::professionals.index')
        ->call('startEdit', $professional->id)
        ->assertSee('Servicio habilitado REPS')
        ->set('professional_document_number', '1144000999')
        ->set('service_code', '302')
        ->call('saveProfessional')
        ->assertHasNoErrors();
    expect($professional->fresh()->only(['document_type', 'document_number', 'service_code']))
        ->toBe(['document_type' => 'CC', 'document_number' => '1144000999', 'service_code' => '302']);

    $patient = Patient::factory()->for($this->tenant)->create(['municipality_code' => null]);
    Livewire::test('pages::patients.index')
        ->call('startEdit', $patient->id)
        ->assertSet('municipality_code', '')
        ->assertSee('02 · Urbana')
        ->set('municipality_code', '7600')
        ->call('registerPatient')
        ->assertHasErrors('municipality_code')
        ->set('municipality_code', '76001')
        ->set('origin_country_code', '862')
        ->call('registerPatient')
        ->assertHasNoErrors();
    expect($patient->fresh()->only(['municipality_code', 'origin_country_code']))->toBe(['municipality_code' => '76001', 'origin_country_code' => '862']);

    $encounter = ripsEncounter($this->tenant);
    $doctor = $encounter->professional->user;
    $this->tenant->users()->attach($doctor->id, ['is_active' => true]);
    $doctor->assignRole(ClinicRole::Medico->value);
    $this->actingAs($doctor);
    Livewire::test('pages::hce.show', ['encounter' => $encounter])
        ->assertSee('25 · Atención del parto y puerperio')
        ->set('user_type_code', '09')
        ->set('disability_issued', true)
        ->set(['newMedication' => 'Losartán', 'newDosage' => '1', 'newFrequency' => 'c/12h', 'newDuration' => '30 días', 'newQuantity' => 60, 'newUnitValue' => '100', 'newDispenseUnit' => '66'])
        ->call('addPrescription')
        ->call('updateProcedureMeta', 0, 'service_code', '302')
        ->assertHasNoErrors()
        ->assertSee('COP 6.000');
    expect($encounter->fresh()->user_type_code)->toBe('09')
        ->and($encounter->fresh()->disability_issued)->toBeTrue()
        ->and($encounter->procedures()->first()->service_code)->toBe('302');
});
