<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AffiliationRegime;
use App\Enums\AppointmentStatus;
use App\Enums\BiologicalSex;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Enums\MuvStatus;
use App\Enums\PaymentModality;
use App\Enums\ProfessionalContractType;
use App\Enums\RipsOperationType;
use App\Enums\ValidationSeverity;
use App\Enums\VisitScheduleStatus;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicScheduleSetting;
use App\Models\ConsultingRoom;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\RipsValidationError;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Rips\ColombianBusinessCalendar;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'ClinicaDemo2026!';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Bloqueado: DemoDataSeeder jamás debe ejecutarse en producción.');
        }

        $tenant = Tenant::query()->updateOrCreate(
            ['subdomain' => 'demo'],
            [
                'name' => 'Clínica Demo Stark Sand',
                'nit' => '901999888-1',
                'reps_code' => '766220999901',
                'timezone' => 'America/Bogota',
                'is_active' => true,
            ],
        );

        (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

        $usersConfig = [
            ['email' => 'admin@clinica.local', 'name' => 'Admin Demo IPS', 'role' => ClinicRole::AdminIps],
            ['email' => 'medico@clinica.local', 'name' => 'Dr. Mateo Vélez Demo', 'role' => ClinicRole::Medico],
            ['email' => 'visitante@clinica.local', 'name' => 'Dra. Sofía Cardona Demo', 'role' => ClinicRole::EspecialistaVisitante],
            ['email' => 'recepcion@clinica.local', 'name' => 'Laura Recepción Demo', 'role' => ClinicRole::Recepcion],
            ['email' => 'facturador@clinica.local', 'name' => 'Carlos Facturación Demo', 'role' => ClinicRole::Facturador],
            ['email' => 'auditor@clinica.local', 'name' => 'Elena Auditoría Demo', 'role' => ClinicRole::Auditor],
        ];

        $seededUsers = [];

        foreach ($usersConfig as $item) {
            $user = User::query()->updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'password' => Hash::make(self::DEMO_PASSWORD),
                    'email_verified_at' => now(),
                ],
            );

            $tenant->users()->syncWithoutDetaching([
                $user->id => ['is_active' => true],
            ]);

            $seededUsers[$item['role']->value] = $user;
        }

        app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $seededUsers): void {
            foreach (ClinicRole::cases() as $role) {
                $seededUsers[$role->value]->assignRole($role->value);
            }

            $doctor = Professional::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $seededUsers[ClinicRole::Medico->value]->id],
                [
                    'document_type' => 'CC',
                    'document_number' => '1144000101',
                    'service_code' => '328',
                    'rethus_number' => 'RETHUS-DEMO-1001',
                    'specialty' => 'Medicina General',
                    'contract_type' => ProfessionalContractType::Staff,
                    'is_active' => true,
                ],
            );

            $visiting = Professional::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $seededUsers[ClinicRole::EspecialistaVisitante->value]->id],
                [
                    'document_type' => 'CC',
                    'document_number' => '1144000202',
                    'service_code' => '302',
                    'rethus_number' => 'RETHUS-DEMO-2002',
                    'specialty' => 'Cardiología',
                    'contract_type' => ProfessionalContractType::VisitingSpecialist,
                    'fee_percentage' => '65.00',
                    'is_active' => true,
                ],
            );

            $room101 = ConsultingRoom::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => 'CONS-101'],
                [
                    'name' => 'Consultorio 101',
                    'floor_or_wing' => 'Piso 1 · Consulta Externa',
                    'specialty_focus' => 'Medicina General',
                    'is_active' => true,
                ],
            );

            $room201 = ConsultingRoom::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => 'CONS-201'],
                [
                    'name' => 'Consultorio 201',
                    'floor_or_wing' => 'Piso 2 · Especialidades',
                    'specialty_focus' => 'Cardiología',
                    'is_active' => true,
                ],
            );

            ConsultingRoom::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => 'CONS-202'],
                [
                    'name' => 'Consultorio 202',
                    'floor_or_wing' => 'Piso 2 · Procedimientos',
                    'specialty_focus' => 'Multiespecialidad',
                    'is_active' => true,
                ],
            );

            $room101->professionals()->syncWithoutDetaching([
                $doctor->id => ['tenant_id' => $tenant->id, 'is_primary' => true],
            ]);

            $room201->professionals()->syncWithoutDetaching([
                $visiting->id => ['tenant_id' => $tenant->id, 'is_primary' => true],
            ]);

            ClinicScheduleSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'slot_interval_minutes' => 15,
                    'grid_start_hour' => 7,
                    'grid_end_hour' => 20,
                    'business_hours' => ClinicScheduleSetting::defaultBusinessHours(),
                    'default_consulting_room' => $room101->name,
                    'allow_double_booking' => false,
                ],
            );

            $contract = PayerContract::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'cucon_code' => 'CUCON-SIIFA-2026-DEMO01'],
                [
                    'payer_nit' => '800088702-2',
                    'payer_name' => 'EPS Demo Salud',
                    'payer_code_eps' => 'EPS999',
                    'payment_modality' => PaymentModality::Evento,
                    'valid_from' => now()->startOfYear()->toDateString(),
                    'valid_until' => now()->endOfYear()->toDateString(),
                    'is_active' => true,
                ],
            );

            $schedule = SpecialistVisitSchedule::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'professional_id' => $visiting->id,
                    'consulting_room' => 'Consultorio 201',
                ],
                [
                    'start_date' => now()->addDay()->toDateString(),
                    'end_date' => now()->addMonths(3)->toDateString(),
                    'start_time' => '08:00:00',
                    'end_time' => '12:00:00',
                    'recurrence_rule' => [
                        'frequency' => 'monthly',
                        'weekdays' => ['FR'],
                        'ordinals' => [1, 3],
                        'label' => '1er y 3er viernes del mes',
                    ],
                    'max_slots' => 10,
                    'slot_duration_minutes' => 20,
                    'status' => VisitScheduleStatus::Published,
                ],
            );

            $docHash = Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1090001112');
            $patient = Patient::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'document_type' => ColombianDocumentType::Cc->value,
                    'document_number_hash' => $docHash,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'document_number_encrypted' => '1090001112',
                    'first_name_encrypted' => 'María Fernanda',
                    'last_name_encrypted' => 'Rojas Demo',
                    'full_name_encrypted' => 'María Fernanda Rojas Demo',
                    'birth_date' => '1988-05-14',
                    'biological_sex' => BiologicalSex::Female,
                    'phone_encrypted' => '3000000001',
                    'municipality_code' => '76001',
                    'zone_code' => '02',
                    'eps_code' => 'EPS999',
                    'affiliation_regime' => AffiliationRegime::Contributivo,
                    'allergies_encrypted' => 'Penicilina e Ibuprofeno',
                    'habeas_data_accepted_at' => now(),
                    'habeas_data_version' => 'ley-1581-2026-v1',
                ],
            );

            $start = now($tenant->timezone)->setTime(9, 0)->utc();
            $appointment = Appointment::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'appointment_code' => 'CIT-DEMO-00001'],
                [
                    'patient_id' => $patient->id,
                    'professional_id' => $doctor->id,
                    'visit_schedule_id' => null,
                    'starts_at' => $start,
                    'ends_at' => $start->copy()->addMinutes(20),
                    'status' => AppointmentStatus::Confirmed,
                    'copay_amount' => '4500.00',
                    'consulting_room' => 'Consultorio 101',
                ],
            );

            Appointment::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'appointment_code' => 'CIT-DEMO-00002'],
                [
                    'patient_id' => $patient->id,
                    'professional_id' => $visiting->id,
                    'visit_schedule_id' => $schedule->id,
                    'starts_at' => $start->copy()->addDay(),
                    'ends_at' => $start->copy()->addDay()->addMinutes(20),
                    'status' => AppointmentStatus::Scheduled,
                    'copay_amount' => '18500.00',
                    'consulting_room' => 'Consultorio 201',
                ],
            );

            $encounter = ClinicalEncounter::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'encounter_number' => 'HCE-DEMO-00001'],
                [
                    'uuid' => (string) Str::uuid(),
                    'patient_id' => $patient->id,
                    'professional_id' => $doctor->id,
                    'appointment_id' => $appointment->id,
                    'payer_contract_id' => $contract->id,
                    'encounter_type' => EncounterType::Outpatient,
                    'location_unit' => 'Consultorio 101',
                    'attention_purpose_code' => '16',
                    'external_cause_code' => '38',
                    'modality_code' => '01',
                    'status' => EncounterStatus::Open,
                    'opened_at' => now()->utc(),
                ],
            );

            ClinicalEvolution::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'encounter_id' => $encounter->id],
                [
                    'chief_complaint_encrypted' => 'Control ambulatorio hipertensión arterial (datos sintéticos)',
                    'subjective_encrypted' => 'Paciente ficticia de demostración en control periódico.',
                    'objective_encrypted' => 'Normohidratada, alerta, sin edemas.',
                    'vital_signs' => [
                        'systolic_bp' => 122,
                        'diastolic_bp' => 78,
                        'heart_rate' => 72,
                        'respiratory_rate' => 16,
                        'temperature_c' => 36.5,
                        'spo2' => 98,
                        'weight_kg' => 62.0,
                        'height_cm' => 164.0,
                        'bmi' => 23.1,
                        'bmi_category' => 'Normal',
                    ],
                    'is_locked' => false,
                    'last_autosaved_at' => now()->utc(),
                ],
            );

            $calendar = app(ColombianBusinessCalendar::class);
            $issuedOk = CarbonImmutable::now('UTC')->subDays(2);
            $dueOk = $calendar->addBusinessDays($issuedOk->setTimezone('America/Bogota'), 22);

            $invoiceOk = HealthInvoice::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'invoice_number' => 'CLIN00001'],
                [
                    'uuid' => (string) Str::uuid(),
                    'payer_contract_id' => $contract->id,
                    'encounter_id' => $encounter->id,
                    'cufe' => hash('sha384', 'CLIN00001|demo'),
                    'dian_status' => DianInvoiceStatus::Accepted,
                    'subtotal_amount' => '85000.00',
                    'copay_amount' => '4500.00',
                    'total_amount' => '85000.00',
                    'paid_amount' => '4500.00',
                    'issued_at' => $issuedOk,
                    'due_radication_date' => $dueOk->toDateString(),
                ],
            );

            RipsTransmission::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'health_invoice_id' => $invoiceOk->id, 'operation_type' => RipsOperationType::FevRips],
                [
                    'uuid' => (string) Str::uuid(),
                    'encounter_id' => $encounter->id,
                    'rips_version' => 'res_948_2026',
                    'muv_status' => MuvStatus::Validated,
                    'cuv_code' => 'CUV-948-DEMO00000001',
                    'validated_at' => now()->utc(),
                    'attempt_count' => 1,
                ],
            );

            $dueAlert = CarbonImmutable::now('America/Bogota')->addDays(2);
            $invoiceRisk = HealthInvoice::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'invoice_number' => 'CLIN00002'],
                [
                    'uuid' => (string) Str::uuid(),
                    'payer_contract_id' => $contract->id,
                    'encounter_id' => $encounter->id,
                    'cufe' => hash('sha384', 'CLIN00002|demo'),
                    'dian_status' => DianInvoiceStatus::Accepted,
                    'subtotal_amount' => '95000.00',
                    'copay_amount' => '0.00',
                    'total_amount' => '95000.00',
                    'paid_amount' => '0.00',
                    'issued_at' => CarbonImmutable::now('UTC')->subDays(26),
                    'due_radication_date' => $dueAlert->toDateString(),
                ],
            );

            $rejectedTx = RipsTransmission::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'health_invoice_id' => $invoiceRisk->id, 'operation_type' => RipsOperationType::FevRips],
                [
                    'uuid' => (string) Str::uuid(),
                    'encounter_id' => $encounter->id,
                    'rips_version' => 'res_948_2026',
                    'muv_status' => MuvStatus::Rejected,
                    'attempt_count' => 1,
                    'last_error_summary' => 'Regla RVC095 rechazada por MUV.',
                ],
            );

            RipsValidationError::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'rips_transmission_id' => $rejectedTx->id, 'rule_code' => 'RVC095'],
                [
                    'severity' => ValidationSeverity::Error,
                    'field_path' => 'usuarios[0].registroSIRAS',
                    'muv_message' => 'Debe ser informado el registro emitido por la plataforma SIRAS cuando el tipo de usuario reportado es 10 - Tomador / Amparado SOAT.',
                    'friendly_hint' => 'Emita una Nota de Ajuste (NA) con el registro SIRAS, sin anular la factura DIAN.',
                    'is_resolved' => false,
                ],
            );

            ErpConnection::query()->updateOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'base_url' => 'https://fluvia.demo.local',
                    'tenant_host' => 'clinica-demo.fluvia.cloud',
                    'api_token_encrypted' => 'demo-fluvia-token-only-dev',
                    'webhook_secret_encrypted' => 'demo-fluvia-webhook-secret-dev',
                    'is_active' => true,
                    'cash_shift_open' => true,
                    'last_verified_at' => now()->utc(),
                ],
            );

            ErpSyncLog::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'idempotency_key' => 'demo-inv-clin00001'],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => HealthInvoice::class,
                    'entity_id' => $invoiceOk->id,
                    'endpoint' => '/api/v1/documentos-venta/sincronizar',
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => 'fluvia_doc_demo001',
                    'payload_summary' => ['invoice_number' => 'CLIN00001', 'cuv_code' => 'CUV-948-DEMO00000001'],
                    'synced_at' => now()->utc(),
                ],
            );
        });
    }
}
