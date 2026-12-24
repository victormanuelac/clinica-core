<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\SupportChannelType;
use App\Models\Tenant;
use App\Models\TenantSupportChannel;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SaveTenantSupportChannelAction
{
    public function __construct(
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     is_enabled: bool,
     *     destination?: string|null,
     *     bot_token?: string|null,
     *     access_token?: string|null,
     *     phone_number_id?: string|null,
     *     notify_on_reply?: bool,
     *     notify_on_status_change?: bool,
     *     notify_on_incident?: bool,
     * }  $data
     */
    public function handle(
        Tenant $tenant,
        User $actor,
        SupportChannelType $channelType,
        array $data,
    ): TenantSupportChannel {
        if (! $actor->hasRole(ClinicRole::AdminIps->value)) {
            throw ValidationException::withMessages([
                'channel' => 'Solo el Administrador IPS puede configurar canales externos de soporte.',
            ]);
        }

        $existing = TenantSupportChannel::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('channel', $channelType->value)
            ->first();

        /** @var array<string, mixed> $existingCreds */
        $existingCreds = $existing instanceof TenantSupportChannel && is_array($existing->credentials_encrypted)
            ? $existing->credentials_encrypted
            : [];

        $destination = trim((string) ($data['destination'] ?? ''));

        if ($channelType === SupportChannelType::Telegram) {
            $newBotToken = trim((string) ($data['bot_token'] ?? ''));
            $credentials = [
                'bot_token' => $newBotToken !== '' ? $newBotToken : (string) ($existingCreds['bot_token'] ?? ''),
            ];
        } else {
            $newAccessToken = trim((string) ($data['access_token'] ?? ''));
            $newPhoneId = trim((string) ($data['phone_number_id'] ?? ''));
            $credentials = [
                'access_token' => $newAccessToken !== '' ? $newAccessToken : (string) ($existingCreds['access_token'] ?? ''),
                'phone_number_id' => $newPhoneId !== '' ? $newPhoneId : (string) ($existingCreds['phone_number_id'] ?? ''),
            ];
        }

        if ($data['is_enabled']) {
            if ($destination === '') {
                throw ValidationException::withMessages([
                    'destination' => $channelType === SupportChannelType::Telegram
                        ? 'Ingresa el Chat ID destino de Telegram antes de activar el canal.'
                        : 'Ingresa el número WhatsApp administrativo destino (ej. +573001234567) antes de activar el canal.',
                ]);
            }

            if ($channelType === SupportChannelType::Telegram && $credentials['bot_token'] === '') {
                throw ValidationException::withMessages([
                    'botToken' => 'Ingresa el Bot Token de Telegram para activar el canal.',
                ]);
            }

            if ($channelType === SupportChannelType::WhatsApp && ($credentials['access_token'] === '' || $credentials['phone_number_id'] === '')) {
                throw ValidationException::withMessages([
                    'whatsappToken' => 'Ingresa el Access Token y el Phone Number ID de WhatsApp Cloud API.',
                ]);
            }
        }

        $channel = TenantSupportChannel::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'channel' => $channelType->value,
            ],
            [
                'is_enabled' => $data['is_enabled'],
                'destination' => $destination !== '' ? Str::limit($destination, 160, '') : null,
                'credentials_encrypted' => $credentials,
                'notify_on_reply' => (bool) ($data['notify_on_reply'] ?? true),
                'notify_on_status_change' => (bool) ($data['notify_on_status_change'] ?? true),
                'notify_on_incident' => (bool) ($data['notify_on_incident'] ?? true),
                'updated_by_user_id' => $actor->id,
                'last_error' => null,
            ],
        );

        $this->auditLog->handle(
            action: AuditAction::Update,
            auditable: $channel,
            actor: $actor,
            metadata: [
                'channel' => $channelType->value,
                'is_enabled' => $channel->is_enabled,
            ],
            tenantId: $tenant->id,
        );

        return $channel->refresh();
    }
}
