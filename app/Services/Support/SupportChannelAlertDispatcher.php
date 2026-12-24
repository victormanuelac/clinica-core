<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Jobs\Support\SendSupportChannelAlertJob;
use App\Models\PlatformIncident;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantSupportChannel;

readonly class SupportChannelAlertDispatcher
{
    /**
     * Despacha avisos estrictamente SIN PHI ni cuerpo del ticket hacia los canales
     * Telegram o WhatsApp habilitados por el AdminIps de la clínica.
     */
    public function notifyTicketEvent(SupportTicket $ticket, string $eventType, string $eventLabel): void
    {
        $column = $eventType === 'reply' ? 'notify_on_reply' : 'notify_on_status_change';

        $channels = TenantSupportChannel::withoutGlobalScopes()
            ->where('tenant_id', $ticket->tenant_id)
            ->where('is_enabled', true)
            ->where($column, true)
            ->get();

        if ($channels->isEmpty()) {
            return;
        }

        $tenant = Tenant::query()->find($ticket->tenant_id);
        $portalUrl = $this->tenantSupportUrl($tenant, $ticket->ticket_number);

        $text = sprintf(
            "[Clinica Core · %s]\n%s\nEstado actual: %s\nIngresa al portal para revisar el hilo: %s\n(Aviso sin datos clínicos · Ley 1581. Nunca pedimos claves ni 2FA por chat.)",
            $ticket->ticket_number,
            $eventLabel,
            $ticket->status->label(),
            $portalUrl,
        );

        foreach ($channels as $channel) {
            if (! $channel->hasCredentials()) {
                continue;
            }

            SendSupportChannelAlertJob::dispatch($channel->id, $text);
        }
    }

    public function notifyIncident(PlatformIncident $incident): void
    {
        if (! $incident->status->isActive()) {
            return;
        }

        $channels = TenantSupportChannel::withoutGlobalScopes()
            ->where('is_enabled', true)
            ->where('notify_on_incident', true)
            ->get();

        if ($channels->isEmpty()) {
            return;
        }

        $statusUrl = rtrim((string) config('app.url', 'http://localhost'), '/').'/estado';
        $text = sprintf(
            "[Clinica Core · %s]\n%s (%s)\nConsulta actualizaciones en: %s",
            $incident->kind->label(),
            $incident->title,
            $incident->status->label(),
            $statusUrl,
        );

        foreach ($channels as $channel) {
            if (! $channel->hasCredentials()) {
                continue;
            }

            SendSupportChannelAlertJob::dispatch($channel->id, $text);
        }
    }

    private function tenantSupportUrl(?Tenant $tenant, string $ticketNumber): string
    {
        $baseDomain = (string) config('tenancy.base_domain', 'localhost');
        $scheme = str_starts_with((string) config('app.url', 'http://localhost'), 'https://') ? 'https' : 'http';

        return $tenant instanceof Tenant
            ? sprintf('%s://%s.%s/soporte?ticket=%s', $scheme, $tenant->subdomain, $baseDomain, $ticketNumber)
            : rtrim((string) config('app.url', 'http://localhost'), '/').'/soporte';
    }
}
