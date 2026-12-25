<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Actions\Audit\RecordAuditLogAction;
use App\Contracts\Rips\DianHealthInvoiceClientInterface;
use App\Enums\AuditAction;
use App\Enums\DianInvoiceStatus;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\User;
use App\Services\Rips\RipsChargeCalculator;
use App\Support\Rips\ColombianBusinessCalendar;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class IssueHealthInvoiceAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private DianHealthInvoiceClientInterface $dianClient,
        private ColombianBusinessCalendar $calendar,
        private RecordAuditLogAction $auditLog,
        private RipsChargeCalculator $charges,
    ) {}

    public function handle(
        ClinicalEncounter $encounter,
        User $actor,
        ?float $overrideSubtotal = null,
        ?string $userTypeCode = null,
    ): HealthInvoice {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $encounter->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para emitir FEV-Salud.');
        }

        return DB::transaction(function () use ($tenant, $encounter, $actor, $overrideSubtotal, $userTypeCode): HealthInvoice {
            $lockedEncounter = ClinicalEncounter::query()
                ->with(['patient', 'payerContract', 'procedures', 'evolution', 'appointment'])
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            $existing = HealthInvoice::query()
                ->where('encounter_id', $lockedEncounter->id)
                ->where('dian_status', DianInvoiceStatus::Accepted)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof HealthInvoice) {
                return $existing;
            }

            if (! $lockedEncounter->isClosed()) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'La atención debe estar firmada y cerrada antes de emitir la factura electrónica.',
                ]);
            }

            if ($lockedEncounter->isReportedWithoutInvoice()) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'Esta atención ya fue reportada al MUV como RIPS sin factura; facturarla duplicaría el reporte.',
                ]);
            }

            $prefix = strtoupper((string) config('services.dian.invoice_prefix', 'CLIN'));
            $latest = HealthInvoice::query()
                ->where('invoice_number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            $nextSeq = 1;

            if ($latest instanceof HealthInvoice && preg_match('/(\d+)$/', $latest->invoice_number, $matches) === 1) {
                $nextSeq = ((int) $matches[1]) + 1;
            }

            $invoiceNumber = sprintf('%s%05d', $prefix, $nextSeq);

            $registeredTotal = $this->charges->registeredTotal($lockedEncounter);
            $subtotal = $overrideSubtotal ?? $registeredTotal;

            if ($subtotal <= 0.0) {
                throw ValidationException::withMessages([
                    'invoice_subtotal' => 'La atención no tiene tarifa registrada. Indique el valor a facturar o use el escenario RIPS sin factura.',
                ]);
            }

            // En pago por evento cada servicio debe tener valor (RVC034): la factura cubre también los CUPS sin tarifa.
            if (
                RipsReference::reportsValues($lockedEncounter)
                && $this->charges->hasUnpricedProcedures($lockedEncounter)
                && $subtotal <= $registeredTotal
            ) {
                throw ValidationException::withMessages([
                    'invoice_subtotal' => sprintf(
                        'Hay CUPS sin tarifa en la atención. Indique el valor total a facturar; debe ser mayor a $%s, que es lo ya registrado.',
                        number_format($registeredTotal, 0, ',', '.'),
                    ),
                ]);
            }

            $appointment = $lockedEncounter->appointment;
            $collected = $appointment !== null ? (float) $appointment->copay_amount : 0.0;
            // Sin pago moderador aplicable (particular, SOAT, ARL), lo recaudado es abono a la factura, no copago.
            $hasModeratorPayment = RipsReference::moderatorConcept($userTypeCode ?? RipsReference::userType($lockedEncounter)) !== RipsReference::CONCEPT_NOT_APPLICABLE;
            $copay = $hasModeratorPayment ? $collected : 0.0;
            $total = $subtotal;

            $timezone = $tenant->timezone !== '' ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota');
            $issuedAt = now()->utc();
            $dueDate = $this->calendar->addBusinessDays(
                $issuedAt->setTimezone($timezone),
                (int) config('clinica.rips.radication_business_days', 22),
            );

            $invoice = HealthInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'uuid' => (string) Str::uuid(),
                'payer_contract_id' => $lockedEncounter->payer_contract_id,
                'encounter_id' => $lockedEncounter->id,
                'invoice_number' => $invoiceNumber,
                'dian_status' => DianInvoiceStatus::Draft,
                'subtotal_amount' => number_format($subtotal, 2, '.', ''),
                'copay_amount' => number_format($copay, 2, '.', ''),
                'total_amount' => number_format($total, 2, '.', ''),
                'paid_amount' => number_format($collected, 2, '.', ''),
                'issued_at' => $issuedAt,
                'due_radication_date' => $dueDate->toDateString(),
            ]);

            $emission = $this->dianClient->emitInvoice($tenant, $invoice, $lockedEncounter);

            $xmlPath = null;

            if ($emission->xmlContent !== '') {
                $xmlPath = sprintf('fev/%d/%s.xml.enc', $tenant->id, $invoice->uuid);
                Storage::disk('local')->put($xmlPath, Crypt::encryptString($emission->xmlContent));
            }

            $invoice->update([
                'cufe' => $emission->cufe !== '' ? $emission->cufe : null,
                'dian_status' => $emission->status,
                'xml_storage_path' => $xmlPath,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $invoice,
                actor: $actor,
                metadata: [
                    'invoice_number' => $invoice->invoice_number,
                    'dian_status' => $invoice->dian_status->value,
                    'cufe' => $invoice->cufe,
                    'subtotal_amount' => $invoice->subtotal_amount,
                    'subtotal_overridden' => $overrideSubtotal !== null,
                    'due_radication_date' => $dueDate->toDateString(),
                ],
                tenantId: $tenant->id,
            );

            return $invoice->refresh();
        });
    }
}
