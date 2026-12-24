<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

readonly class RedactPhiLogProcessor implements ProcessorInterface
{
    /**
     * Claves sensibles de PHI/PII y credenciales que jamás deben persistirse en logs técnicos (Ley 1581).
     *
     * @var array<int, string>
     */
    private const array SENSITIVE_KEYS = [
        'document_number',
        'document_number_encrypted',
        'full_name',
        'full_name_encrypted',
        'first_name',
        'last_name',
        'phone',
        'email',
        'address',
        'allergies',
        'allergies_encrypted',
        'chief_complaint',
        'subjective',
        'objective',
        'analysis',
        'plan',
        'personal_history',
        'active_medications',
        'prescriptions',
        'orders',
        'addendum_text',
        'consent_content',
        'signer_name',
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'refresh_token',
        'api_token',
        'webhook_secret',
        'authorization',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        /** @var array<string, mixed> $sanitizedContext */
        $sanitizedContext = $this->sanitizeArray($record->context);
        /** @var array<string, mixed> $sanitizedExtra */
        $sanitizedExtra = $this->sanitizeArray($record->extra);
        $sanitizedMessage = $this->sanitizeMessage($record->message);

        return $record->with(
            message: $sanitizedMessage,
            context: $sanitizedContext,
            extra: $sanitizedExtra,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function sanitizeArray(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->sanitizeMessage($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $needle) {
            if ($normalized === $needle || str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function sanitizeMessage(string $message): string
    {
        // Redacta correos electrónicos accidentales y Bearer tokens en mensajes técnicos
        $redacted = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $message) ?? $message;

        return preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $redacted) ?? $redacted;
    }
}
