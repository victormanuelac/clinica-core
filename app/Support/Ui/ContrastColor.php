<?php

declare(strict_types=1);

namespace App\Support\Ui;

class ContrastColor
{
    private const string DARK_TEXT = '#1C1008';

    private const string LIGHT_TEXT = '#FDFAF6';

    public static function forHex(string $hexColor): string
    {
        $hex = ltrim(trim($hexColor), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            return self::DARK_TEXT;
        }

        $red = hexdec(substr($hex, 0, 2)) / 255;
        $green = hexdec(substr($hex, 2, 2)) / 255;
        $blue = hexdec(substr($hex, 4, 2)) / 255;

        $luminance = (0.2126 * self::linearize($red))
            + (0.7152 * self::linearize($green))
            + (0.0722 * self::linearize($blue));

        return $luminance > 0.36 ? self::DARK_TEXT : self::LIGHT_TEXT;
    }

    private static function linearize(float $channel): float
    {
        return $channel <= 0.03928
            ? $channel / 12.92
            : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
