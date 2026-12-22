<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Contracts\Rips\DianHealthInvoiceClientInterface;
use App\Data\Rips\DianEmissionResult;
use App\Enums\DianInvoiceStatus;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use RuntimeException;

readonly class HttpDianHealthInvoiceClient implements DianHealthInvoiceClientInterface
{
    public function emitInvoice(
        Tenant $tenant,
        HealthInvoice $invoice,
        ClinicalEncounter $encounter,
    ): DianEmissionResult {
        $baseUrl = rtrim((string) config('services.dian.base_url', ''), '/');
        $token = (string) config('services.dian.token', '');
        $timeout = max(5, (int) config('services.dian.timeout_seconds', 15));

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('El proveedor DIAN Anexo Sector Salud no está configurado.');
        }

        $response = Http::baseUrl($baseUrl)
            ->withToken($token)
            ->acceptJson()
            ->timeout($timeout)
            ->post('/api/v1/fev-salud/emit', [
                'tenant_nit' => $tenant->nit,
                'reps_code' => $tenant->reps_code,
                'invoice_number' => $invoice->invoice_number,
                'encounter_number' => $encounter->encounter_number,
                'cucon' => $encounter->payerContract?->cucon_code,
                'subtotal_amount' => $invoice->subtotal_amount,
                'copay_amount' => $invoice->copay_amount,
                'total_amount' => $invoice->total_amount,
                'issued_at' => ($invoice->issued_at ?? now()->utc())->toIso8601String(),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error emitiendo FEV-Salud ante proveedor DIAN (HTTP %d).',
                $response->status(),
            ));
        }

        $accepted = (bool) $response->json('accepted', false);
        $cufe = (string) $response->json('cufe', '');
        $xml = (string) $response->json('xml', '');

        if ($accepted && ($cufe === '' || $xml === '')) {
            throw new RuntimeException('El proveedor DIAN aceptó la factura pero omitió CUFE o XML.');
        }

        return new DianEmissionResult(
            accepted: $accepted,
            cufe: $cufe,
            xmlContent: $xml,
            status: $accepted ? DianInvoiceStatus::Accepted : DianInvoiceStatus::Rejected,
            message: (string) ($response->json('message') ?? ($accepted ? 'Aceptada por DIAN' : 'Rechazada por DIAN')),
        );
    }
}
