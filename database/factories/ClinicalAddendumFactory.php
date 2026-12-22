<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClinicalAddendum;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalAddendum>
 */
class ClinicalAddendumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $text = 'Se precisa ajuste en frecuencia de medicación ambulatoria tras revisión de resultados.';

        return [
            'tenant_id' => Tenant::factory(),
            'evolution_id' => ClinicalEvolution::factory(),
            'encounter_id' => ClinicalEncounter::factory(),
            'author_user_id' => User::factory(),
            'reason' => 'Precisión posológica post-cierre',
            'addendum_text_encrypted' => $text,
            'integrity_hash_sha256' => hash('sha256', $text),
        ];
    }
}
