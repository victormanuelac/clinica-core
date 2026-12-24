<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Contracts\Support\SupportChannelClientInterface;
use App\Enums\ClinicRole;
use App\Enums\SupportChannelType;
use App\Models\TenantSupportChannel;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

readonly class TestTenantSupportChannelAction
{
    public function __construct(
        private SupportChannelClientInterface $client,
    ) {}

    public function handle(TenantSupportChannel $channel, User $actor): bool
    {
        if (! $actor->hasRole(ClinicRole::AdminIps->value)) {
            throw ValidationException::withMessages([
                'channel' => 'Solo el Administrador IPS puede probar canales externos.',
            ]);
        }

        if (! $channel->hasCredentials()) {
            throw ValidationException::withMessages([
                'channel' => 'Guarda primero las credenciales y el destino del canal antes de probar.',
            ]);
        }

        /** @var array<string, mixed> $creds */
        $creds = $channel->credentials_encrypted ?? [];
        $destination = trim((string) $channel->destination);
        $message = sprintf(
            '[Clinica Core] Prueba exitosa del canal %s. Los avisos de soporte jamás incluirán PHI ni el contenido de tickets (Ley 1581).',
            $channel->channel->label(),
        );

        try {
            if ($channel->channel === SupportChannelType::Telegram) {
                $this->client->sendTelegram(
                    botToken: (string) ($creds['bot_token'] ?? ''),
                    chatId: $destination,
                    message: $message,
                );
            } else {
                $this->client->sendWhatsApp(
                    accessToken: (string) ($creds['access_token'] ?? ''),
                    phoneNumberId: (string) ($creds['phone_number_id'] ?? ''),
                    recipientPhone: $destination,
                    message: $message,
                );
            }

            $channel->forceFill([
                'last_tested_at' => now()->utc(),
                'last_error' => null,
            ])->save();

            return true;
        } catch (Throwable $e) {
            $channel->forceFill([
                'last_error' => Str::limit($e->getMessage(), 280, ''),
            ])->save();

            return false;
        }
    }
}
