<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Illuminate\Support\Str;

readonly class PlainTextPdfBuilder
{
    /**
     * Genera un documento PDF 1.4 válido y portable en PHP puro.
     *
     * @param  array<int, string>  $rawLines
     */
    public function build(array $rawLines): string
    {
        $wrappedLines = [];

        foreach ($rawLines as $line) {
            $normalized = $this->toPdfSafeAscii($line);

            foreach (explode("\n", wordwrap($normalized, 84, "\n", true)) as $chunk) {
                $wrappedLines[] = $chunk;
            }
        }

        $streamLines = ["BT\n/F1 10 Tf\n44 760 Td\n14 TL"];

        foreach (array_slice($wrappedLines, 0, 48) as $index => $textLine) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $textLine);

            if ($index === 0) {
                $streamLines[] = sprintf('(%s) Tj', $escaped);
            } else {
                $streamLines[] = sprintf('T* (%s) Tj', $escaped);
            }
        }

        $streamLines[] = 'ET';
        $stream = implode("\n", $streamLines);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream),
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$body."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($objects as $num => $_body) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n".$xrefOffset."\n%%EOF";

        return $pdf;
    }

    private function toPdfSafeAscii(string $value): string
    {
        $ascii = Str::ascii($value, 'es');

        return preg_replace('/[^\x20-\x7E]/', ' ', $ascii) ?? $ascii;
    }
}
