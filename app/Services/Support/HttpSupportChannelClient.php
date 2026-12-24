<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Contracts\Support\SupportChannelClientInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

readonly class HttpSupportChannelClient implements SupportChannelClientInterface
{
    public function sendTelegram(string $botToken, string $chatId, string $message): void
    {
        $response = Http::timeout(8)
            ->retry(2, 200)
            ->acceptJson()
            ->post(sprintf('https://api.telegram.org/bot%s/sendMessage', $botToken), [
                'chat_id' => $chatId,
                'text' => $message,
                'disable_web_page_preview' => true,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('Error enviando aviso por Telegram (HTTP %d).', $response->status()));
        }
    }

    public function sendWhatsApp(
        string $accessToken,
        string $phoneNumberId,
        string $recipientPhone,
        string $message,
    ): void {
        $normalizedPhone = preg_replace('/\D+/', '', $recipientPhone) ?? $recipientPhone;

        $response = Http::timeout(8)
            ->retry(2, 200)
            ->withToken($accessToken)
            ->acceptJson()
            ->post(sprintf('https://graph.facebook.com/v21.0/%s/messages', urlencode($phoneNumberId)), [
                'messaging_product' => 'whatsapp',
                'to' => $normalizedPhone,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $message,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('Error enviando aviso por WhatsApp Cloud API (HTTP %d).', $response->status()));
        }
    }
}
