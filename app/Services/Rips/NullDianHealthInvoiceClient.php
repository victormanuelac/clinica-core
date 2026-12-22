<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Contracts\Rips\DianHealthInvoiceClientInterface;
use App\Data\Rips\DianEmissionResult;
use App\Enums\DianInvoiceStatus;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\Tenant;

readonly class NullDianHealthInvoiceClient implements DianHealthInvoiceClientInterface
{
    public function emitInvoice(
        Tenant $tenant,
        HealthInvoice $invoice,
        ClinicalEncounter $encounter,
    ): DianEmissionResult {
        $issuedAt = ($invoice->issued_at ?? now()->utc())->setTimezone('America/Bogota');
        $contract = $encounter->payerContract;
        $payerNit = $contract !== null ? $contract->payer_nit : $tenant->nit;
        $cufeSeed = implode('|', [
            $invoice->invoice_number,
            $issuedAt->format('Y-m-d'),
            $issuedAt->format('H:i:s-05:00'),
            number_format((float) $invoice->subtotal_amount, 2, '.', ''),
            '01',
            '0.00',
            number_format((float) $invoice->total_amount, 2, '.', ''),
            $tenant->nit,
            $payerNit,
        ]);
        $cufe = hash('sha384', $cufeSeed);

        $reps = htmlspecialchars((string) ($tenant->reps_code ?? ''), ENT_XML1, 'UTF-8');
        $cucon = htmlspecialchars($contract !== null ? $contract->cucon_code : '', ENT_XML1, 'UTF-8');
        $invNum = htmlspecialchars($invoice->invoice_number, ENT_XML1, 'UTF-8');
        $nit = htmlspecialchars($tenant->nit, ENT_XML1, 'UTF-8');

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">
  <ext:UBLExtensions>
    <ext:UBLExtension>
      <ext:ExtensionContent>
        <SectorSalud xmlns="urn:minsalud:colombia:fev:salud:2026">
          <CodigoPrestador>{$reps}</CodigoPrestador>
          <CUCON>{$cucon}</CUCON>
          <ModalidadAtencion>{$encounter->modality_code}</ModalidadAtencion>
          <NumeroAtencion>{$encounter->encounter_number}</NumeroAtencion>
        </SectorSalud>
      </ext:ExtensionContent>
    </ext:UBLExtension>
  </ext:UBLExtensions>
  <cbc:ID>{$invNum}</cbc:ID>
  <cbc:UUID schemeID="CUFE-SHA384">{$cufe}</cbc:UUID>
  <cbc:IssueDate>{$issuedAt->format('Y-m-d')}</cbc:IssueDate>
  <cbc:IssueTime>{$issuedAt->format('H:i:s-05:00')}</cbc:IssueTime>
  <cbc:DocumentCurrencyCode>COP</cbc:DocumentCurrencyCode>
  <cac:AccountingSupplierParty>
    <cac:Party>
      <cac:PartyTaxScheme>
        <cbc:CompanyID>{$nit}</cbc:CompanyID>
      </cac:PartyTaxScheme>
    </cac:Party>
  </cac:AccountingSupplierParty>
  <cac:LegalMonetaryTotal>
    <cbc:LineExtensionAmount currencyID="COP">{$invoice->subtotal_amount}</cbc:LineExtensionAmount>
    <cbc:PayableAmount currencyID="COP">{$invoice->total_amount}</cbc:PayableAmount>
  </cac:LegalMonetaryTotal>
</Invoice>
XML;

        return new DianEmissionResult(
            accepted: true,
            cufe: $cufe,
            xmlContent: $xml,
            status: DianInvoiceStatus::Accepted,
            message: 'FEV-Salud aceptada en modo pruebas/simulación DIAN.',
        );
    }
}
