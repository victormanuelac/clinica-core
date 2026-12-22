<?php

declare(strict_types=1);

namespace App\Contracts\Rips;

use App\Data\Rips\MuvSubmissionResult;
use App\Models\RipsTransmission;
use App\Models\Tenant;

interface MuvClientInterface
{
    public function submitPackage(
        Tenant $tenant,
        RipsTransmission $transmission,
        string $ripsJson,
        ?string $fevXml = null,
    ): MuvSubmissionResult;
}
