<?php

declare(strict_types=1);

namespace App\Contracts\Clinical;

use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;

interface ClinicalDocumentPdfRendererInterface
{
    public function render(
        Tenant $tenant,
        ClinicalEncounter $encounter,
        ClinicalDocumentToken $token,
        ClinicalDocumentType $documentType,
        string $verificationUrl,
    ): string;
}
