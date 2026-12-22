<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Models\CalendarSync;

class NullGoogleCalendarClient implements GoogleCalendarClientInterface
{
    public function buildAuthorizationUrl(string $state, string $redirectUri): string
    {
        return route('integrations.google-calendar.callback', [
            'state' => $state,
            'code' => 'null-driver-auth-code',
        ]);
    }

    /**
     * @return array{
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_in: int,
     *     email: string|null,
     * }
     */
    public function exchangeAuthorizationCode(string $code, string $redirectUri): array
    {
        return [
            'access_token' => 'null-access-'.substr(sha1($code), 0, 12),
            'refresh_token' => 'null-refresh-'.substr(sha1($code), 12, 12),
            'expires_in' => 3600,
            'email' => null,
        ];
    }

    /**
     * @return array{
     *     access_token: string,
     *     expires_in: int,
     * }
     */
    public function refreshAccessToken(CalendarSync $sync): array
    {
        return [
            'access_token' => 'null-refreshed-token-'.$sync->id,
            'expires_in' => 3600,
        ];
    }

    public function upsertEvent(
        CalendarSync $sync,
        GoogleCalendarEventPayload $payload,
        ?string $existingEventId = null,
    ): string {
        return $existingEventId ?? 'gcal-'.$payload->appointmentCode;
    }

    public function deleteEvent(CalendarSync $sync, string $eventId): void
    {
        // Controlador simulado sin llamadas HTTP externas para entorno local y pruebas.
    }

    /**
     * @return array<int, array{start: string, end: string}>
     */
    public function fetchBusyIntervals(
        CalendarSync $sync,
        string $timeMinIso,
        string $timeMaxIso,
    ): array {
        return [];
    }
}
