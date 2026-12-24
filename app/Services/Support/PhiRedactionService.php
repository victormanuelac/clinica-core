<?php

declare(strict_types=1);

namespace App\Services\Support;

readonly class PhiRedactionService
{
    /**
     * Redacta correos, tokens Bearer y secuencias numéricas de documentos/teléfonos (7-12 dígitos)
     * para minimizar fuga accidental de PHI/PII en campos libres de soporte y CSAT (Ley 1581).
     */
    public function redact(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $trimmed = trim($text);

        if ($trimmed === '') {
            return '';
        }

        $redacted = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $trimmed) ?? $trimmed;
        $redacted = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $redacted) ?? $redacted;

        return preg_replace('/(?<!SUP-\d{4}-)\b\d{7,12}\b/', '[REDACTED_ID]', $redacted) ?? $redacted;
    }
}
