<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\HealthInvoice;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Pdf\PlainTextPdfBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

readonly class BuildRipsRadicationPackageAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private PlainTextPdfBuilder $pdfBuilder,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * Construye el paquete ZIP de radicación (JSON RIPS + XML DIAN + PDF FEV + Certificado CUV).
     *
     * @return array{path: string, filename: string}
     */
    public function handle(RipsTransmission $transmission, User $actor): array
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $transmission->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para exportar paquete RIPS.');
        }

        $transmission->loadMissing(['healthInvoice.payerContract', 'encounter']);
        $invoice = $transmission->healthInvoice;
        $encounter = $transmission->encounter;

        $baseLabel = $invoice instanceof HealthInvoice
            ? $invoice->invoice_number
            : ($transmission->note_number ?? ($encounter !== null ? $encounter->encounter_number : $transmission->uuid));
        $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '-', $baseLabel) ?: 'rips';

        $tempPath = tempnam(sys_get_temp_dir(), 'rips_pkg_');

        if ($tempPath === false) {
            throw new RuntimeException('No fue posible reservar archivo temporal para el paquete ZIP.');
        }

        $zip = new ZipArchive;

        if ($zip->open($tempPath, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('No fue posible inicializar el archivo ZIP de radicación.');
        }

        if ($transmission->json_storage_path !== null && Storage::disk('local')->exists($transmission->json_storage_path)) {
            $ripsJson = Crypt::decryptString(Storage::disk('local')->get($transmission->json_storage_path));
            $zip->addFromString(sprintf('RIPS-%s.json', $safeBase), $ripsJson);
        }

        if ($invoice instanceof HealthInvoice) {
            if ($invoice->xml_storage_path !== null && Storage::disk('local')->exists($invoice->xml_storage_path)) {
                $fevXml = Crypt::decryptString(Storage::disk('local')->get($invoice->xml_storage_path));
                $zip->addFromString(sprintf('FEV-%s.xml', $safeBase), $fevXml);
            }

            $contract = $invoice->payerContract;
            $cuconLabel = $contract !== null ? $contract->cucon_code : 'PARTICULAR';

            $invoicePdf = $this->pdfBuilder->build([
                strtoupper($tenant->name).' | NIT: '.$tenant->nit.' | REPS: '.($tenant->reps_code ?? 'SIN-REPS'),
                'FACTURA ELECTRONICA DE VENTA SECTOR SALUD (REPRESENTACION GRAFICA)',
                str_repeat('-', 78),
                'Factura No: '.$invoice->invoice_number,
                'CUFE: '.($invoice->cufe ?? 'PENDIENTE'),
                'Estado DIAN: '.$invoice->dian_status->label(),
                'Pagador / CUCON: '.$cuconLabel,
                'Fecha Emision (Bogota): '.($invoice->issued_at?->setTimezone($tenant->timezone)->format('Y-m-d H:i:s') ?? 'N/D'),
                'Fecha Limite 22 Dias Habiles: '.($invoice->due_radication_date?->toDateString() ?? 'N/D'),
                'Subtotal: COP '.$invoice->subtotal_amount.' | Copago: COP '.$invoice->copay_amount.' | Total: COP '.$invoice->total_amount,
                'CUV MUV Asociado: '.($transmission->cuv_code ?? 'PENDIENTE'),
            ]);

            $zip->addFromString(sprintf('FEV-%s.pdf', $safeBase), $invoicePdf);
        }

        $cuvPdf = $this->pdfBuilder->build([
            strtoupper($tenant->name).' | NIT: '.$tenant->nit.' | REPS: '.($tenant->reps_code ?? 'SIN-REPS'),
            'CERTIFICADO DE VALIDACION MUV - RESOLUCION 948 DE 2026',
            str_repeat('-', 78),
            'Transmision UUID: '.$transmission->uuid,
            'Escenario RIPS: '.$transmission->operation_type->label(),
            'Version RIPS: '.$transmission->rips_version,
            'Estado MUV: '.$transmission->muv_status->label(),
            'CUV (Codigo Unico de Validacion): '.($transmission->cuv_code ?? 'PENDIENTE'),
            'Fecha Validacion: '.($transmission->validated_at?->setTimezone($tenant->timezone)->format('Y-m-d H:i:s') ?? 'PENDIENTE'),
            'Huella SHA-256 JSON RIPS: '.($transmission->json_sha256 ?? 'N/D'),
            'Nota de Ajuste: '.($transmission->note_number ?? 'NO APLICA'),
        ]);
        $zip->addFromString(sprintf('CERTIFICADO-CUV-%s.pdf', $safeBase), $cuvPdf);

        if ($transmission->cuv_ack_storage_path !== null && Storage::disk('local')->exists($transmission->cuv_ack_storage_path)) {
            $ackJson = Crypt::decryptString(Storage::disk('local')->get($transmission->cuv_ack_storage_path));
            $zip->addFromString(sprintf('ACUSE-MUV-%s.json', $safeBase), $ackJson);
        }

        $zip->close();

        $this->auditLog->handle(
            action: AuditAction::Export,
            auditable: $transmission,
            actor: $actor,
            metadata: [
                'transmission_uuid' => $transmission->uuid,
                'cuv_code' => $transmission->cuv_code,
                'package_name' => sprintf('paquete-fev-rips-%s.zip', strtolower($safeBase)),
            ],
            tenantId: $tenant->id,
        );

        return [
            'path' => $tempPath,
            'filename' => sprintf('paquete-fev-rips-%s.zip', strtolower($safeBase)),
        ];
    }
}
