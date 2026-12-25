<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\DianInvoiceStatus;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Enums\ValidationSeverity;
use App\Jobs\Rips\SubmitRipsToMuvJob;
use App\Models\ClinicalEncounter;
use App\Models\RipsTransmission;
use App\Models\RipsValidationError;
use App\Models\User;
use App\Services\Rips\MuvErrorTranslator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class QueueRipsForMuvAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private MuvErrorTranslator $translator,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(RipsTransmission $transmission, User $actor): RipsTransmission
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $transmission->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para encolar RIPS al MUV.');
        }

        $queued = DB::transaction(function () use ($tenant, $transmission, $actor): RipsTransmission {
            // Mismo orden de bloqueo que la generación (atención → transmisión) para evitar interbloqueos.
            $encounter = $transmission->encounter_id !== null
                ? ClinicalEncounter::query()->lockForUpdate()->find($transmission->encounter_id)
                : null;

            $locked = RipsTransmission::query()
                ->with(['healthInvoice'])
                ->lockForUpdate()
                ->findOrFail($transmission->id);

            if ($locked->muv_status === MuvStatus::Validated) {
                return $locked;
            }

            if ($encounter instanceof ClinicalEncounter) {
                $this->assertSingleReport($locked, $encounter);
            }

            if ($locked->json_storage_path === null) {
                throw new RuntimeException('La transmisión RIPS no cuenta con archivo JSON generado.');
            }

            $invoice = $locked->healthInvoice;

            if (
                $locked->operation_type === RipsOperationType::FevRips
                && ($invoice === null || $invoice->dian_status !== DianInvoiceStatus::Accepted || $invoice->xml_storage_path === null)
            ) {
                $translated = $this->translator->translate(['rule_code' => 'FEV001']);

                $locked->update([
                    'muv_status' => MuvStatus::Rejected,
                    'last_error_summary' => $translated['muv_message'],
                ]);

                RipsValidationError::query()->create([
                    'tenant_id' => $tenant->id,
                    'rips_transmission_id' => $locked->id,
                    'rule_code' => $translated['rule_code'],
                    'severity' => ValidationSeverity::from($translated['severity']),
                    'field_path' => $translated['field_path'],
                    'muv_message' => $translated['muv_message'],
                    'friendly_hint' => $translated['friendly_hint'],
                    'is_resolved' => false,
                ]);

                return $locked->load(['validationErrors', 'healthInvoice', 'encounter']);
            }

            $locked->update([
                'muv_status' => MuvStatus::Queued,
                'last_error_summary' => null,
            ]);

            $this->auditLog->handle(
                action: AuditAction::RipsSubmit,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'transmission_uuid' => $locked->uuid,
                    'muv_status' => MuvStatus::Queued->value,
                ],
                tenantId: $tenant->id,
            );

            return $locked;
        });

        if ($queued->muv_status === MuvStatus::Queued) {
            SubmitRipsToMuvJob::dispatch($tenant->id, $queued->id, $actor->id);
        }

        return $queued->refresh()->load(['validationErrors', 'healthInvoice', 'encounter']);
    }

    /**
     * Una atención se reporta al Ministerio con factura o sin factura, nunca por ambas vías.
     */
    private function assertSingleReport(RipsTransmission $transmission, ClinicalEncounter $encounter): void
    {
        if (
            $transmission->operation_type === RipsOperationType::RipsSinFactura
            && ($transmission->muv_status === MuvStatus::Superseded || $encounter->hasAcceptedHealthInvoice())
        ) {
            throw ValidationException::withMessages([
                'encounter_id' => 'La atención ya tiene factura electrónica; envíe la transmisión FEV + RIPS en lugar del RIPS sin factura.',
            ]);
        }

        if ($transmission->operation_type === RipsOperationType::FevRips && $encounter->isReportedWithoutInvoice()) {
            throw ValidationException::withMessages([
                'encounter_id' => 'Esta atención ya fue reportada al MUV como RIPS sin factura; no puede reportarse también con FEV.',
            ]);
        }
    }
}
