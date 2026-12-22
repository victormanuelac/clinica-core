<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Models\CalendarSync;

interface GoogleCalendarClientInterface
{
    public function buildAuthorizationUrl(string $state, string $redirectUri): string;

    /**
     * @return array{
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_in: int,
     *     email: string|null,
     * }
     */
    public function exchangeAuthorizationCode(string $code, string $redirectUri): array;

    /**
     * @return array{
     *     access_token: string,
     *     expires_in: int,
     * }
     */
    public function refreshAccessToken(CalendarSync $sync): array;

    public function upsertEvent(
        CalendarSync $sync,
        GoogleCalendarEventPayload $payload,
        ?string $existingEventId = null,
    ): string;

    public function deleteEvent(CalendarSync $sync, string $eventId): void;

    /**
     * @return array<int, array{start: string, end: string}>
     */
    public function fetchBusyIntervals(
        CalendarSync $sync,
        string $timeMinIso,
        string $timeMaxIso,
    ): array;
}
