<?php

declare(strict_types=1);

use App\Support\Ui\ContrastColor;

test('ContrastColor selects dark ink on light backgrounds and light ink on dark backgrounds', function (string $backgroundHex, string $expectedInk): void {
    expect(ContrastColor::forHex($backgroundHex))->toBe($expectedInk);
})->with([
    'cream surface' => ['#FDFAF6', '#1C1008'],
    'warm sand' => ['#F5F0EA', '#1C1008'],
    'warning amber' => ['#F4A261', '#1C1008'],
    'stark brand orange' => ['#C2410C', '#FDFAF6'],
    'stark danger red' => ['#B91C1C', '#FDFAF6'],
    'stark dark' => ['#1C1008', '#FDFAF6'],
    'short hex white' => ['#fff', '#1C1008'],
    'invalid fallback' => ['not-a-hex', '#1C1008'],
]);
