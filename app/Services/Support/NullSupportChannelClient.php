<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Contracts\Support\SupportChannelClientInterface;

readonly class NullSupportChannelClient implements SupportChannelClientInterface
{
    public function sendTelegram(string $botToken, string $chatId, string $message): void
    {
        // Modo pruebas / simulación local sin llamadas externas.
    }

    public function sendWhatsApp(
        string $accessToken,
        string $phoneNumberId,
        string $recipientPhone,
        string $message,
    ): void {
        // Modo pruebas / simulación local sin llamadas externas.
    }
}
