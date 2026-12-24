<?php

declare(strict_types=1);

namespace App\Enums;

enum EncounterType: string
{
    case Outpatient = 'outpatient';
    case Telemedicine = 'telemedicine';
    case Teleorientation = 'teleorientation';
    case EmergencyFuture = 'emergency_future';

    public function label(): string
    {
        return match ($this) {
            self::Outpatient => 'Consulta ambulatoria',
            self::Telemedicine => 'Teleconsulta (permite prescripción)',
            self::Teleorientation => 'Teleorientación (sin prescripción · Res. 1644/2026)',
            self::EmergencyFuture => 'Urgencias (futuro)',
        };
    }

    public function allowsPrescriptions(): bool
    {
        return $this !== self::Teleorientation;
    }

    public function defaultRipsModality(): string
    {
        return match ($this) {
            self::Outpatient => '01',
            self::Telemedicine, self::Teleorientation => '06',
            self::EmergencyFuture => '01',
        };
    }
}
