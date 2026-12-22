<?php

declare(strict_types=1);

namespace App\Enums;

enum EncounterType: string
{
    case Outpatient = 'outpatient';
    case Telemedicine = 'telemedicine';
    case EmergencyFuture = 'emergency_future';

    public function label(): string
    {
        return match ($this) {
            self::Outpatient => 'Consulta ambulatoria',
            self::Telemedicine => 'Telemedicina',
            self::EmergencyFuture => 'Urgencias (futuro)',
        };
    }

    public function defaultRipsModality(): string
    {
        return match ($this) {
            self::Outpatient => '01',
            self::Telemedicine => '06',
            self::EmergencyFuture => '01',
        };
    }
}
