<?php

declare(strict_types=1);

use App\Actions\Clinical\AutosaveClinicalEvolutionAction;
use App\Actions\Clinical\CloseClinicalEncounterAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\EncounterStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalAddendum;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('doctor can sign and close clinical encounter, compute SHA-256 hash, lock edits, and append immutable addenda', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-inmutable']);
    $doctor = User::factory()->create(['name' => 'Dr. Andrés Silva']);
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'rethus_number' => 'RETHUS-2026-7711',
        ]);

        $patient = Patient::factory()->for($tenant)->create();
        $appointment = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'status' => AppointmentStatus::InProgress,
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'appointment_id' => $appointment->id,
            'status' => EncounterStatus::Open,
        ]);

        $evolution = ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'subjective_encrypted' => 'Control clínico ambulatorio.',
            'is_locked' => false,
        ]);

        $cie10 = DiagnosisCode::query()->where('code', 'I10X')->firstOrFail();
        $cups = CupsProcedure::query()->where('code', '890201')->firstOrFail();

        $diagnosis = ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_code_id' => $cie10->id,
            'code' => $cie10->code,
            'description' => $cie10->description,
        ]);

        $procedure = ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_procedure_id' => $cups->id,
            'cups_code' => $cups->code,
            'description' => $cups->description,
        ]);

        $this->actingAs($doctor);

        Livewire::test('pages::hce.show', ['encounter' => $encounter])
            ->call('closeAndSign')
            ->assertHasNoErrors();

        $encounter->refresh();
        $evolution->refresh();

        expect($encounter->status)->toBe(EncounterStatus::ClosedSigned)
            ->and($encounter->integrity_hash_sha256)->not->toBeNull()
            ->and(strlen((string) $encounter->integrity_hash_sha256))->toBe(64)
            ->and($evolution->is_locked)->toBeTrue()
            ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);

        // Verificar inmutabilidad estricta (Res. 1995/1999): bloquear UPDATE/DELETE en capa de dominio
        expect(fn () => $encounter->update(['location_unit' => 'Alterado']))->toThrow(LogicException::class)
            ->and(fn () => $encounter->delete())->toThrow(LogicException::class)
            ->and(fn () => $evolution->update(['subjective_encrypted' => 'Alterado']))->toThrow(LogicException::class)
            ->and(fn () => $evolution->delete())->toThrow(LogicException::class)
            ->and(fn () => $diagnosis->update(['code' => 'Z000']))->toThrow(LogicException::class)
            ->and(fn () => $procedure->delete())->toThrow(LogicException::class)
            ->and(fn () => app(AutosaveClinicalEvolutionAction::class)->handle($encounter, ['subjective' => 'Otro'], $doctor))
            ->toThrow(ValidationException::class);

        // Verificar nota aclaratoria (clinical_addenda) e inmutabilidad de la nota aclaratoria
        Livewire::test('pages::hce.show', ['encounter' => $encounter])
            ->set('showAddendumForm', true)
            ->set('addendumReason', 'Aclaración de dosis')
            ->set('addendumText', 'Se indica tomar Losartán 50 mg en la mañana y noche.')
            ->call('submitAddendum')
            ->assertHasNoErrors()
            ->assertSee('Aclaración de dosis');

        $addendum = ClinicalAddendum::query()->where('encounter_id', $encounter->id)->firstOrFail();

        $rawAddendum = DB::table('clinical_addenda')->where('id', $addendum->id)->first();
        expect($rawAddendum->addendum_text_encrypted)->not->toContain('Losartán')
            ->and(fn () => $addendum->update(['reason' => 'Alterada']))->toThrow(LogicException::class)
            ->and(fn () => $addendum->delete())->toThrow(LogicException::class);

        // Verificar auditoría de firma y addendum sin PHI
        $signAudit = AuditLog::query()
            ->where('auditable_type', ClinicalEncounter::class)
            ->where('auditable_id', $encounter->id)
            ->where('action', AuditAction::Sign)
            ->first();

        $addendumAudit = AuditLog::query()
            ->where('auditable_type', ClinicalAddendum::class)
            ->where('auditable_id', $addendum->id)
            ->where('action', AuditAction::Addendum)
            ->first();

        expect($signAudit)->not->toBeNull()
            ->and($signAudit->metadata['integrity_hash_sha256'] ?? null)->toBe($encounter->integrity_hash_sha256)
            ->and($addendumAudit)->not->toBeNull()
            ->and($addendumAudit->metadata)->not->toHaveKey('addendum_text');
    });
});

test('closing encounter requires SOAP content and at least one diagnosis, and respects RBAC/tenant isolation', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-sign-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-sign-b']);

    $doctorA = User::factory()->create();
    $auditorA = User::factory()->create();
    $doctorB = User::factory()->create();

    $tenantA->users()->attach([$doctorA->id, $auditorA->id], ['is_active' => true]);
    $tenantB->users()->attach($doctorB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($doctorA, $auditorA, $tenantA, $tenantB, $doctorB): void {
        $doctorA->assignRole(ClinicRole::Medico->value);
        $auditorA->assignRole(ClinicRole::Auditor->value);

        $encounter = ClinicalEncounter::factory()->for($tenantA)->create([
            'professional_id' => Professional::factory()->for($tenantA)->create(['user_id' => $doctorA->id])->id,
        ]);
        ClinicalEvolution::factory()->for($tenantA)->create([
            'encounter_id' => $encounter->id,
            'chief_complaint_encrypted' => null,
            'subjective_encrypted' => null,
            'objective_encrypted' => null,
            'analysis_encrypted' => null,
            'plan_encrypted' => null,
        ]);

        // Sin contenido SOAP ni diagnóstico falla al firmar
        expect(fn () => app(CloseClinicalEncounterAction::class)->handle($encounter, $doctorA))
            ->toThrow(ValidationException::class);

        $this->actingAs($auditorA);
        Livewire::test('pages::hce.show', ['encounter' => $encounter])
            ->call('closeAndSign')
            ->assertForbidden();

        // Tenant B no puede firmar atención del Tenant A
        app(TenantContext::class)->runForTenant($tenantB, function () use ($doctorB, $encounter): void {
            $doctorB->assignRole(ClinicRole::Medico->value);
            expect(fn () => app(CloseClinicalEncounterAction::class)->handle($encounter, $doctorB))
                ->toThrow(RuntimeException::class);
        });
    });
});
