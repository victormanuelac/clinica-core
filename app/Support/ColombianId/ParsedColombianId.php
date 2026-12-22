<?php

declare(strict_types=1);

namespace App\Support\ColombianId;

use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;

readonly class ParsedColombianId
{
    public function __construct(
        public ColombianDocumentType $documentType,
        public string $documentNumber,
        public string $firstName,
        public string $lastName,
        public ?string $birthDate,
        public ?BiologicalSex $biologicalSex,
    ) {}
}
