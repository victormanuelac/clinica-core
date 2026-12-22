<?php

declare(strict_types=1);

namespace App\Support\ColombianId;

use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use DateTimeImmutable;

class ColombianIdParser
{
    /**
     * Interpreta cadenas provenientes de lector PDF417 o QR de cédula colombiana.
     *
     * Formatos soportados:
     * 1. JSON estructurado (QR Cédula Digital / lector configurado).
     * 2. Pipe-delimited: `CC|1098765432|GOMEZ|LOPEZ|MARIA|FERNANDA|1990-05-14|F`
     * 3. Etiquetado (`DOC=1098765432;APE=GOMEZ LOPEZ;NOM=MARIA FERNANDA;FN=19900514;SEXO=F`).
     * 4. Trama compacta PDF417 con prefijo `PubDSK` o bloques separados por espacios/control.
     */
    public function parse(string $rawPayload): ?ParsedColombianId
    {
        $trimmed = trim($rawPayload);

        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '{')) {
            return $this->parseJson($trimmed);
        }

        if (str_contains($trimmed, '|')) {
            return $this->parsePipeDelimited($trimmed);
        }

        if (preg_match('/\b(DOC|NUIP|NOM|APE)\s*[:=]/i', $trimmed) === 1) {
            return $this->parseKeyValue($trimmed);
        }

        return $this->parseCompactPdf417($trimmed);
    }

    private function parseJson(string $payload): ?ParsedColombianId
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return null;
        }

        $docNumber = $this->cleanDigits((string) ($decoded['document_number'] ?? $decoded['nuip'] ?? $decoded['documento'] ?? ''));

        if ($docNumber === '') {
            return null;
        }

        $firstName = $this->normalizeName((string) ($decoded['first_name'] ?? $decoded['nombres'] ?? ''));
        $lastName = $this->normalizeName((string) ($decoded['last_name'] ?? $decoded['apellidos'] ?? ''));

        if ($firstName === '' && $lastName === '') {
            return null;
        }

        $docType = ColombianDocumentType::tryFrom(strtoupper((string) ($decoded['document_type'] ?? 'CC'))) ?? ColombianDocumentType::Cc;
        $birthDate = $this->normalizeBirthDate((string) ($decoded['birth_date'] ?? $decoded['fecha_nacimiento'] ?? ''));
        $sex = $this->normalizeSex((string) ($decoded['sex'] ?? $decoded['sexo'] ?? ''));

        return new ParsedColombianId(
            documentType: $docType,
            documentNumber: $docNumber,
            firstName: $firstName,
            lastName: $lastName,
            birthDate: $birthDate,
            biologicalSex: $sex,
        );
    }

    private function parsePipeDelimited(string $payload): ?ParsedColombianId
    {
        $parts = array_map('trim', explode('|', $payload));

        if (count($parts) < 4) {
            return null;
        }

        $maybeType = strtoupper($parts[0]);
        $docType = ColombianDocumentType::tryFrom($maybeType);
        $offset = $docType !== null ? 1 : 0;
        $docType ??= ColombianDocumentType::Cc;

        $docNumber = $this->cleanDigits($parts[$offset]);

        if ($docNumber === '') {
            return null;
        }

        $remaining = array_slice($parts, $offset + 1);

        // Soporta `AP1|AP2|NOM1|NOM2|FECHA|SEXO` (6+) o `APELLIDOS|NOMBRES|FECHA|SEXO` (4)
        if (count($remaining) >= 6) {
            $lastName = $this->normalizeName($remaining[0].' '.$remaining[1]);
            $firstName = $this->normalizeName($remaining[2].' '.$remaining[3]);
            $birthDate = $this->normalizeBirthDate($remaining[4]);
            $sex = $this->normalizeSex($remaining[5]);
        } else {
            $lastName = $this->normalizeName($remaining[0] ?? '');
            $firstName = $this->normalizeName($remaining[1] ?? '');
            $birthDate = $this->normalizeBirthDate($remaining[2] ?? '');
            $sex = $this->normalizeSex($remaining[3] ?? '');
        }

        if ($firstName === '' && $lastName === '') {
            return null;
        }

        return new ParsedColombianId(
            documentType: $docType,
            documentNumber: $docNumber,
            firstName: $firstName,
            lastName: $lastName,
            birthDate: $birthDate,
            biologicalSex: $sex,
        );
    }

    private function parseKeyValue(string $payload): ?ParsedColombianId
    {
        $pairs = preg_split('/[;\r\n]+/', $payload) ?: [];
        $map = [];

        foreach ($pairs as $pair) {
            if (! preg_match('/^\s*([A-Za-z_]+)\s*[:=]\s*(.+?)\s*$/', $pair, $matches)) {
                continue;
            }

            $map[strtoupper($matches[1])] = $matches[2];
        }

        $docNumber = $this->cleanDigits($map['DOC'] ?? $map['NUIP'] ?? $map['DOCUMENTO'] ?? '');

        if ($docNumber === '') {
            return null;
        }

        $firstName = $this->normalizeName($map['NOM'] ?? $map['NOMBRES'] ?? '');
        $lastName = $this->normalizeName($map['APE'] ?? $map['APELLIDOS'] ?? '');

        if ($firstName === '' && $lastName === '') {
            return null;
        }

        $docType = ColombianDocumentType::tryFrom(strtoupper($map['TIPO'] ?? 'CC')) ?? ColombianDocumentType::Cc;
        $birthDate = $this->normalizeBirthDate($map['FN'] ?? $map['NACIMIENTO'] ?? '');
        $sex = $this->normalizeSex($map['SEXO'] ?? $map['SEX'] ?? '');

        return new ParsedColombianId(
            documentType: $docType,
            documentNumber: $docNumber,
            firstName: $firstName,
            lastName: $lastName,
            birthDate: $birthDate,
            biologicalSex: $sex,
        );
    }

    private function parseCompactPdf417(string $payload): ?ParsedColombianId
    {
        $sanitized = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $payload) ?? $payload;

        if (! preg_match('/\b(\d{6,12})\s+([A-ZÁÉÍÓÚÑ\s]{4,})\s+([MF])\s*(\d{8})\b/u', mb_strtoupper($sanitized, 'UTF-8'), $matches)) {
            return null;
        }

        $docNumber = ltrim($matches[1], '0');

        if ($docNumber === '') {
            return null;
        }

        $nameTokens = array_values(array_filter(preg_split('/\s+/', trim($matches[2])) ?: []));

        if (count($nameTokens) < 2) {
            return null;
        }

        $splitAt = count($nameTokens) >= 4 ? 2 : 1;
        $lastName = $this->normalizeName(implode(' ', array_slice($nameTokens, 0, $splitAt)));
        $firstName = $this->normalizeName(implode(' ', array_slice($nameTokens, $splitAt)));

        return new ParsedColombianId(
            documentType: ColombianDocumentType::Cc,
            documentNumber: $docNumber,
            firstName: $firstName,
            lastName: $lastName,
            birthDate: $this->normalizeBirthDate($matches[4]),
            biologicalSex: $this->normalizeSex($matches[3]),
        );
    }

    private function cleanDigits(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        return ltrim($digits, '0');
    }

    private function normalizeName(string $value): string
    {
        $collapsed = trim((string) preg_replace('/\s+/', ' ', $value));

        if ($collapsed === '') {
            return '';
        }

        return mb_convert_case(mb_strtolower($collapsed, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    private function normalizeBirthDate(string $value): ?string
    {
        $clean = trim($value);

        if ($clean === '') {
            return null;
        }

        foreach (['Y-m-d', 'Ymd', 'd/m/Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $clean);

            if ($parsed instanceof DateTimeImmutable && $parsed->format($format) === $clean) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }

    private function normalizeSex(string $value): ?BiologicalSex
    {
        return match (strtoupper(trim($value))) {
            'M', 'MASCULINO', 'HOMBRE' => BiologicalSex::Male,
            'F', 'FEMENINO', 'MUJER' => BiologicalSex::Female,
            'I', 'INDETERMINADO' => BiologicalSex::Intersex,
            default => null,
        };
    }
}
