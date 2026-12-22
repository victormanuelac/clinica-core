<?php

declare(strict_types=1);

namespace App\Support\Clinical;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

readonly class ClinicalQrGenerator
{
    public function svgForUrl(string $url, int $size = 140): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 1),
            new SvgImageBackEnd,
        );

        $writer = new Writer($renderer);
        $svg = $writer->writeString($url);

        return preg_replace('/<\?xml[^?]*\?>\s*/', '', $svg) ?? $svg;
    }
}
