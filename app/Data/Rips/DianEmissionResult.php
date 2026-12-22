<?php

declare(strict_types=1);

namespace App\Data\Rips;

use App\Enums\DianInvoiceStatus;

readonly class DianEmissionResult
{
    public function __construct(
        public bool $accepted,
        public string $cufe,
        public string $xmlContent,
        public DianInvoiceStatus $status,
        public string $message,
    ) {}
}
