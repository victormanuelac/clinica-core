<?php

declare(strict_types=1);

namespace App\Contracts\Rips;

use App\Data\Rips\DianEmissionResult;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\Tenant;

interface DianHealthInvoiceClientInterface
{
    public function emitInvoice(
        Tenant $tenant,
        HealthInvoice $invoice,
        ClinicalEncounter $encounter,
    ): DianEmissionResult;
}
