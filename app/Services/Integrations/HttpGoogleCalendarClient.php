<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Models\CalendarSync;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpGoogleCalendarClient implements GoogleCalendarClientInterface
{
    private const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const CALENDAR_API_BASE = 'https://www.googleapis.com/calendar/v3';

    private const USERINFO_ENDPOINT = 'https://www.googleapis.com/oauth2/v2/userinfo';

    public function buildAuthorizationUrl(string $state, string $redirectUri): string
    {
        $clientId = (string) config('services.google_calendar.client_id', '');

        if ($clientId === '') {
            throw new RuntimeException('Falta configurar GOOGLE_CALENDAR_CLIENT_ID para vincular Gmail.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', [
                'https://www.googleapis.com/auth/calendar.events',
                'https://www.googleapis.com/auth/calendar.readonly',
                'https://www.googleapis.com/auth/userinfo.email',
            ]),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);

        return self::AUTH_ENDPOINT.'?'.$query;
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
        $response = Http::asForm()
            ->timeout(10)
            ->retry(2, 200)
            ->post(self::TOKEN_ENDPOINT, [
                'code' => $code,
                'client_id' => (string) config('services.google_calendar.client_id', ''),
                'client_secret' => (string) config('services.google_calendar.client_secret', ''),
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error intercambiando código OAuth2 con Google (HTTP %d).',
                $response->status(),
            ));
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $accessToken = (string) ($body['access_token'] ?? '');

        if ($accessToken === '') {
            throw new RuntimeException('Google OAuth2 no retornó access_token.');
        }

        $email = $this->resolveGoogleAccountEmail($accessToken);

        return [
            'access_token' => $accessToken,
            'refresh_token' => isset($body['refresh_token']) && is_string($body['refresh_token']) ? $body['refresh_token'] : null,
            'expires_in' => is_numeric($body['expires_in'] ?? null) ? (int) $body['expires_in'] : 3600,
            'email' => $email,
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
        if (! is_string($sync->refresh_token_encrypted) || $sync->refresh_token_encrypted === '') {
            throw new RuntimeException(sprintf(
                'No existe refresh_token válido para CalendarSync #%d.',
                $sync->id,
            ));
        }

        $response = Http::asForm()
            ->timeout(10)
            ->retry(2, 200)
            ->post(self::TOKEN_ENDPOINT, [
                'client_id' => (string) config('services.google_calendar.client_id', ''),
                'client_secret' => (string) config('services.google_calendar.client_secret', ''),
                'refresh_token' => $sync->refresh_token_encrypted,
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'No fue posible renovar el token OAuth2 de CalendarSync #%d (HTTP %d).',
                $sync->id,
                $response->status(),
            ));
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $accessToken = (string) ($body['access_token'] ?? '');

        if ($accessToken === '') {
            throw new RuntimeException(sprintf(
                'Google no devolvió access_token al renovar CalendarSync #%d.',
                $sync->id,
            ));
        }

        return [
            'access_token' => $accessToken,
            'expires_in' => is_numeric($body['expires_in'] ?? null) ? (int) $body['expires_in'] : 3600,
        ];
    }

    public function upsertEvent(
        CalendarSync $sync,
        GoogleCalendarEventPayload $payload,
        ?string $existingEventId = null,
    ): string {
        $token = $this->resolveValidAccessToken($sync);
        $calendarId = urlencode($sync->calendar_id !== '' ? $sync->calendar_id : 'primary');

        // Ley 1581: únicamente resumen genérico, ubicación y horario (CERO PHI/PII).
        $googleBody = [
            'summary' => $payload->summary,
            'location' => $payload->consultingRoom,
            'start' => [
                'dateTime' => $payload->startsAtIso,
            ],
            'end' => [
                'dateTime' => $payload->endsAtIso,
            ],
        ];

        if ($existingEventId !== null && $existingEventId !== '') {
            $url = sprintf('%s/calendars/%s/events/%s', self::CALENDAR_API_BASE, $calendarId, urlencode($existingEventId));
            $response = $this->authorizedRequest($token)->patch($url, $googleBody);
        } else {
            $url = sprintf('%s/calendars/%s/events', self::CALENDAR_API_BASE, $calendarId);
            $response = $this->authorizedRequest($token)->post($url, $googleBody);
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Fallo sincronizando evento "%s" en Google Calendar (HTTP %d).',
                $payload->appointmentCode,
                $response->status(),
            ));
        }

        $eventId = $response->json('id');

        if (! is_string($eventId) || $eventId === '') {
            throw new RuntimeException(sprintf(
                'Google Calendar no devolvió id de evento para "%s".',
                $payload->appointmentCode,
            ));
        }

        return $eventId;
    }

    public function deleteEvent(CalendarSync $sync, string $eventId): void
    {
        $token = $this->resolveValidAccessToken($sync);
        $calendarId = urlencode($sync->calendar_id !== '' ? $sync->calendar_id : 'primary');
        $url = sprintf('%s/calendars/%s/events/%s', self::CALENDAR_API_BASE, $calendarId, urlencode($eventId));

        $response = $this->authorizedRequest($token)->delete($url);

        if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
            throw new RuntimeException(sprintf(
                'No fue posible eliminar evento "%s" de Google Calendar (HTTP %d).',
                $eventId,
                $response->status(),
            ));
        }
    }

    /**
     * @return array<int, array{start: string, end: string}>
     */
    public function fetchBusyIntervals(
        CalendarSync $sync,
        string $timeMinIso,
        string $timeMaxIso,
    ): array {
        $token = $this->resolveValidAccessToken($sync);
        $calendarId = $sync->calendar_id !== '' ? $sync->calendar_id : 'primary';

        $response = $this->authorizedRequest($token)->post(self::CALENDAR_API_BASE.'/freeBusy', [
            'timeMin' => $timeMinIso,
            'timeMax' => $timeMaxIso,
            'items' => [
                ['id' => $calendarId],
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'No fue posible consultar bloqueos FreeBusy en Google Calendar para CalendarSync #%d (HTTP %d).',
                $sync->id,
                $response->status(),
            ));
        }

        $busy = $response->json('calendars.'.$calendarId.'.busy');

        if (! is_array($busy)) {
            return [];
        }

        $intervals = [];

        foreach ($busy as $slot) {
            if (is_array($slot) && is_string($slot['start'] ?? null) && is_string($slot['end'] ?? null)) {
                $intervals[] = [
                    'start' => $slot['start'],
                    'end' => $slot['end'],
                ];
            }
        }

        return $intervals;
    }

    private function resolveValidAccessToken(CalendarSync $sync): string
    {
        $needsRefresh = ! is_string($sync->access_token_encrypted)
            || $sync->access_token_encrypted === ''
            || ($sync->token_expires_at !== null && $sync->token_expires_at->subMinute()->isPast());

        if ($needsRefresh && is_string($sync->refresh_token_encrypted) && $sync->refresh_token_encrypted !== '') {
            $refreshed = $this->refreshAccessToken($sync);

            $sync->update([
                'access_token_encrypted' => $refreshed['access_token'],
                'token_expires_at' => now()->addSeconds($refreshed['expires_in']),
            ]);

            return $refreshed['access_token'];
        }

        if (! is_string($sync->access_token_encrypted) || $sync->access_token_encrypted === '') {
            throw new RuntimeException(sprintf(
                'No existe token OAuth2 activo para CalendarSync #%d.',
                $sync->id,
            ));
        }

        return $sync->access_token_encrypted;
    }

    private function resolveGoogleAccountEmail(string $accessToken): ?string
    {
        $response = $this->authorizedRequest($accessToken)->get(self::USERINFO_ENDPOINT);

        if (! $response->successful()) {
            return null;
        }

        $email = $response->json('email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    private function authorizedRequest(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 200);
    }
}
