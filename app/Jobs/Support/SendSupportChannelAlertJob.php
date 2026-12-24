<?php

declare(strict_types=1);

namespace App\Jobs\Support;

use App\Contracts\Support\SupportChannelClientInterface;
use App\Enums\SupportChannelType;
use App\Models\TenantSupportChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

class SendSupportChannelAlertJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    /**
     * El mensaje recibido DEBE ser estrictamente operativo (sin PHI ni cuerpo del ticket).
     */
    public function __construct(
        public readonly int $tenantSupportChannelId,
        public readonly string $alertText,
    ) {
        $this->onQueue('integrations');
    }

    public function handle(SupportChannelClientInterface $client): void
    {
        $channel = TenantSupportChannel::withoutGlobalScopes()->find($this->tenantSupportChannelId);

        if (! $channel instanceof TenantSupportChannel || ! $channel->is_enabled || ! $channel->hasCredentials()) {
            return;
        }

        /** @var array<string, mixed> $creds */
        $creds = $channel->credentials_encrypted ?? [];
        $destination = trim((string) $channel->destination);

        try {
            if ($channel->channel === SupportChannelType::Telegram) {
                $client->sendTelegram(
                    botToken: (string) ($creds['bot_token'] ?? ''),
                    chatId: $destination,
                    message: $this->alertText,
                );
            } else {
                $client->sendWhatsApp(
                    accessToken: (string) ($creds['access_token'] ?? ''),
                    phoneNumberId: (string) ($creds['phone_number_id'] ?? ''),
                    recipientPhone: $destination,
                    message: $this->alertText,
                );
            }

            $channel->forceFill([
                'last_dispatched_at' => now()->utc(),
                'last_error' => null,
            ])->save();
        } catch (Throwable $e) {
            $channel->forceFill([
                'last_error' => Str::limit($e->getMessage(), 280, ''),
            ])->save();

            throw $e;
        }
    }
}
