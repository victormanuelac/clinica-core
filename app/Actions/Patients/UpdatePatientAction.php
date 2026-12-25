<?php

declare(strict_types=1);

namespace App\Actions\Patients;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AffiliationRegime;
use App\Enums\AuditAction;
use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use App\Jobs\Integrations\SyncPatientToFluviaJob;
use App\Models\ErpConnection;
use App\Models\Patient;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class UpdatePatientAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     document_type: string|ColombianDocumentType,
     *     document_number: string,
     *     first_name: string,
     *     last_name: string,
     *     birth_date: string,
     *     biological_sex: string|BiologicalSex,
     *     phone?: string|null,
     *     email?: string|null,
     *     address?: string|null,
     *     municipality_code?: string|null,
     *     zone_code?: string,
     *     residence_country_code?: string|null,
     *     origin_country_code?: string|null,
     *     eps_code?: string|null,
     *     affiliation_regime?: string|AffiliationRegime|null,
     *     vida_code?: string|null,
     *     allergies?: string|null,
     * }  $data
     */
    public function handle(Patient $patient, array $data, User $actor): Patient
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $patient->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para actualizar el paciente.');
        }

        $docType = $data['document_type'] instanceof ColombianDocumentType
            ? $data['document_type']
            : ColombianDocumentType::from($data['document_type']);

        $normalizedNumber = Patient::normalizeDocumentNumber($data['document_number']);

        if ($normalizedNumber === '') {
            throw ValidationException::withMessages([
                'document_number' => 'El número de documento es obligatorio.',
            ]);
        }

        $blindHash = Patient::blindIndex($tenantId, $docType, $normalizedNumber);

        return DB::transaction(function () use ($patient, $data, $actor, $tenantId, $docType, $normalizedNumber, $blindHash): Patient {
            $duplicateExists = Patient::query()
                ->where('document_type', $docType->value)
                ->where('document_number_hash', $blindHash)
                ->whereKeyNot($patient->id)
                ->lockForUpdate()
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'document_number' => 'Ya existe otro paciente registrado con este tipo y número de documento.',
                ]);
            }

            $firstName = trim($data['first_name']);
            $lastName = trim($data['last_name']);
            $regime = $data['affiliation_regime'] ?? null;

            $patient->update([
                'document_type' => $docType,
                'document_number_hash' => $blindHash,
                'document_number_encrypted' => $normalizedNumber,
                'first_name_encrypted' => $firstName,
                'last_name_encrypted' => $lastName,
                'full_name_encrypted' => trim($firstName.' '.$lastName),
                'birth_date' => $data['birth_date'],
                'biological_sex' => $data['biological_sex'] instanceof BiologicalSex
                    ? $data['biological_sex']
                    : BiologicalSex::from($data['biological_sex']),
                'phone_encrypted' => ($data['phone'] ?? '') !== '' ? trim((string) $data['phone']) : null,
                'email_encrypted' => ($data['email'] ?? '') !== '' ? trim((string) $data['email']) : null,
                'address_encrypted' => ($data['address'] ?? '') !== '' ? trim((string) $data['address']) : null,
                'municipality_code' => ($data['municipality_code'] ?? '') !== '' ? trim((string) $data['municipality_code']) : null,
                'zone_code' => ($data['zone_code'] ?? '') !== '' ? $data['zone_code'] : $patient->zone_code,
                'residence_country_code' => ($data['residence_country_code'] ?? '') !== '' ? (string) $data['residence_country_code'] : $patient->residence_country_code,
                'origin_country_code' => array_key_exists('origin_country_code', $data) ? (($data['origin_country_code'] ?? '') !== '' ? (string) $data['origin_country_code'] : null) : $patient->origin_country_code,
                'eps_code' => ($data['eps_code'] ?? '') !== '' ? strtoupper(trim((string) $data['eps_code'])) : null,
                'affiliation_regime' => match (true) {
                    $regime instanceof AffiliationRegime => $regime,
                    is_string($regime) && $regime !== '' => AffiliationRegime::from($regime),
                    default => null,
                },
                'vida_code' => ($data['vida_code'] ?? '') !== '' ? trim((string) $data['vida_code']) : null,
                'allergies_encrypted' => ($data['allergies'] ?? '') !== '' ? trim((string) $data['allergies']) : null,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $patient,
                actor: $actor,
                metadata: ['patient_uuid' => $patient->uuid],
                tenantId: $tenantId,
            );

            $erpConnection = ErpConnection::query()->first();

            if ($erpConnection instanceof ErpConnection && $erpConnection->canDispatch()) {
                SyncPatientToFluviaJob::dispatch(
                    $tenantId,
                    $patient->id,
                    'tp-'.$patient->uuid.'-'.now()->timestamp,
                )->afterCommit();
            }

            return $patient;
        });
    }
}
