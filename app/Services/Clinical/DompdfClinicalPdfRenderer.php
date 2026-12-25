<?php

declare(strict_types=1);

namespace App\Services\Clinical;

use App\Contracts\Clinical\ClinicalDocumentPdfRendererInterface;
use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;
use App\Support\Clinical\ClinicalQrGenerator;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\View;

readonly class DompdfClinicalPdfRenderer implements ClinicalDocumentPdfRendererInterface
{
    public function __construct(
        private ClinicalQrGenerator $qrGenerator,
    ) {}

    public function render(
        Tenant $tenant,
        ClinicalEncounter $encounter,
        ClinicalDocumentToken $token,
        ClinicalDocumentType $documentType,
        string $verificationUrl,
    ): string {
        $encounter->loadMissing([
            'patient',
            'professional.user',
            'evolution',
            'diagnoses',
            'procedures',
            'addenda.author',
            'informedConsents',
        ]);

        $qrSvg = $this->qrGenerator->svgForUrl($verificationUrl, 128);
        $qrDataUri = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);

        $html = View::make('prints.clinical-document', [
            'tenant' => $tenant,
            'encounter' => $encounter,
            'token' => $token,
            'documentType' => $documentType,
            'verificationUrl' => $verificationUrl,
            'qrSvg' => $qrSvg,
            'qrDataUri' => $qrDataUri,
            'isPdfRender' => true,
        ])->render();

        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsHtml5ParserEnabled(true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
