<?php

declare(strict_types=1);

namespace App\Data\Rips;

readonly class MuvSubmissionResult
{
    /**
     * @param  array<int, array{
     *     rule_code: string,
     *     severity: string,
     *     field_path: string,
     *     muv_message: string,
     * }>  $errors
     */
    public function __construct(
        public bool $validated,
        public ?string $cuvCode,
        public string $officialMessage,
        public array $errors = [],
        public ?string $ackPayloadJson = null,
    ) {}
}
