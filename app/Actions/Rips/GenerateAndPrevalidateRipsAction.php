<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Enums\ValidationSeverity;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\RipsTransmission;
use App\Models\RipsValidationError;
use App\Models\User;
use App\Services\Rips\Rips2026JsonSerializer;
use App\Services\Rips\RipsPreValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class GenerateAndPrevalidateRipsAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private Rips2026JsonSerializer $serializer,
        private RipsPreValidator $preValidator,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     cups_code?: string|null,
     *     cie10_code?: string|null,
     *     cie11_code?: string|null,
     *     cie11_name?: string|null,
     *     authorization_number?: string|null,
     *     siras_registration_number?: string|null,
     *     user_type_code?: string|null,
     * }  $overrides
     */
    public function handle(
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        User $actor,
        ?HealthInvoice $invoice = null,
        ?string $noteNumber = null,
        array $overrides = [],
    ): RipsTransmission {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $encounter->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para generar JSON RIPS.');
        }

        return DB::transaction(function () use ($tenant, $encounter, $operationType, $actor, $invoice, $noteNumber, $overrides): RipsTransmission {
            $lockedEncounter = ClinicalEncounter::query()
                ->with(['patient', 'professional.user', 'payerContract', 'evolution', 'diagnoses', 'procedures.cupsProcedure', 'appointment'])
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            if ($operationType === RipsOperationType::FevRips) {
                if ($lockedEncounter->isReportedWithoutInvoice()) {
                    throw ValidationException::withMessages([
                        'encounter_id' => 'Esta atención ya fue reportada al MUV como RIPS sin factura; no puede reportarse también con FEV.',
                    ]);
                }

                // El borrador automático sin factura (HU-09) deja de aplicar cuando la atención se factura.
                RipsTransmission::query()
                    ->where('encounter_id', $lockedEncounter->id)
                    ->where('operation_type', RipsOperationType::RipsSinFactura->value)
                    ->whereIn('muv_status', [
                        MuvStatus::Pending->value,
                        MuvStatus::Prevalidated->value,
                        MuvStatus::Rejected->value,
                    ])
                    ->update(['muv_status' => MuvStatus::Superseded->value]);
            }

            // El RIPS sin factura exige un número de envío propio y único (T04).
            if ($operationType === RipsOperationType::RipsSinFactura) {
                $noteNumber ??= RipsTransmission::nextNoteNumber($operationType);
            }

            $payload = $this->serializer->serialize(
                tenant: $tenant,
                encounter: $lockedEncounter,
                operationType: $operationType,
                invoice: $invoice,
                noteNumber: $noteNumber,
                overrides: $overrides,
            );

            $jsonString = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $jsonSha256 = hash('sha256', $jsonString);

            $findings = $this->preValidator->validate(
                payload: $payload,
                tenant: $tenant,
                encounter: $lockedEncounter,
                operationType: $operationType,
                invoice: $invoice,
            );

            $hasBlockingError = collect($findings)
                ->contains(static fn (array $item): bool => $item['severity'] === ValidationSeverity::Error->value);

            $uuid = (string) Str::uuid();
            $storagePath = sprintf('rips/%d/%s.json.enc', $tenant->id, $uuid);
            Storage::disk('local')->put($storagePath, Crypt::encryptString($jsonString));

            $transmission = RipsTransmission::query()->create([
                'tenant_id' => $tenant->id,
                'uuid' => $uuid,
                'health_invoice_id' => $invoice?->id,
                'encounter_id' => $lockedEncounter->id,
                'operation_type' => $operationType,
                'rips_version' => (string) config('clinica.rips.version', 'res_948_2026'),
                'note_number' => $noteNumber,
                'json_storage_path' => $storagePath,
                'json_sha256' => $jsonSha256,
                'muv_status' => $hasBlockingError ? MuvStatus::Rejected : MuvStatus::Prevalidated,
            ]);

            foreach ($findings as $finding) {
                RipsValidationError::query()->create([
                    'tenant_id' => $tenant->id,
                    'rips_transmission_id' => $transmission->id,
                    'rule_code' => $finding['rule_code'],
                    'severity' => ValidationSeverity::from($finding['severity']),
                    'field_path' => $finding['field_path'],
                    'muv_message' => $finding['muv_message'],
                    'friendly_hint' => $finding['friendly_hint'],
                    'is_resolved' => false,
                ]);
            }

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $transmission,
                actor: $actor,
                metadata: [
                    'transmission_uuid' => $transmission->uuid,
                    'operation_type' => $operationType->value,
                    'muv_status' => $transmission->muv_status->value,
                    'error_count' => count($findings),
                    'json_sha256' => $jsonSha256,
                ],
                tenantId: $tenant->id,
            );

            return $transmission->load(['validationErrors', 'encounter', 'healthInvoice']);
        });
    }
}
