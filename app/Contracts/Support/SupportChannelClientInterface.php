<?php

declare(strict_types=1);

namespace App\Contracts\Support;

interface SupportChannelClientInterface
{
    /**
     * Envía un aviso operativo estrictamente SIN PHI ni cuerpo del ticket vía Telegram Bot API.
     */
    public function sendTelegram(string $botToken, string $chatId, string $message): void;

    /**
     * Envía un aviso operativo estrictamente SIN PHI ni cuerpo del ticket vía WhatsApp Cloud API.
     */
    public function sendWhatsApp(
        string $accessToken,
        string $phoneNumberId,
        string $recipientPhone,
        string $message,
    ): void;
}
