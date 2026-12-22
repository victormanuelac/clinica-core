<?php

declare(strict_types=1);

namespace App\Data\Integrations;

readonly class GoogleCalendarEventPayload
{
    public function __construct(
        public string $appointmentCode,
        public string $summary,
        public string $startsAtIso,
        public string $endsAtIso,
        public ?string $consultingRoom = null,
    ) {}

    /**
     * Construye el payload mínimo libre de PHI/PII (Ley 1581 de 2012).
     *
     * @return array{
     *     appointment_code: string,
     *     summary: string,
     *     start: array{dateTime: string, timeZone: string},
     *     end: array{dateTime: string, timeZone: string},
     *     location: string|null,
     * }
     */
    public function toArray(): array
    {
        $timezone = (string) config('clinica.display_timezone', 'America/Bogota');

        return [
            'appointment_code' => $this->appointmentCode,
            'summary' => $this->summary,
            'start' => [
                'dateTime' => $this->startsAtIso,
                'timeZone' => $timezone,
            ],
            'end' => [
                'dateTime' => $this->endsAtIso,
                'timeZone' => $timezone,
            ],
            'location' => $this->consultingRoom,
        ];
    }
}
