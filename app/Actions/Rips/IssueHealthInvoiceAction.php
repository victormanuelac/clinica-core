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
use App\Support\Rips\ColombianBusinessCalendar;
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
    ) {}

    public function handle(
        ClinicalEncounter $encounter,
        User $actor,
        ?float $overrideSubtotal = null,
    ): HealthInvoice {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $encounter->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para emitir FEV-Salud.');
        }

        return DB::transaction(function () use ($tenant, $encounter, $actor, $overrideSubtotal): HealthInvoice {
            $lockedEncounter = ClinicalEncounter::query()
                ->with(['payerContract', 'procedures', 'appointment'])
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

            $proceduresTotal = (float) $lockedEncounter->procedures->sum(
                static fn ($proc): float => (float) ($proc->unit_value ?? 0) * $proc->quantity,
            );
            $subtotal = $overrideSubtotal ?? $proceduresTotal;

            if ($subtotal <= 0.0) {
                throw ValidationException::withMessages([
                    'invoice_subtotal' => 'La atención no tiene tarifa registrada. Indique el valor a facturar o use el escenario RIPS sin factura.',
                ]);
            }

            $appointment = $lockedEncounter->appointment;
            $copay = $appointment !== null ? (float) $appointment->copay_amount : 0.0;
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
                'paid_amount' => number_format($copay, 2, '.', ''),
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
