<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AffiliationRegime;
use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use App\Models\Patient;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake('es_ES')->firstName();
        $lastName = fake('es_ES')->lastName().' '.fake('es_ES')->lastName();
        $documentNumber = (string) fake()->unique()->numerify('10########');

        return [
            'tenant_id' => Tenant::factory(),
            'document_type' => ColombianDocumentType::Cc,
            'document_number_hash' => fn (array $attributes): string => Patient::blindIndex(
                (int) $attributes['tenant_id'],
                $attributes['document_type'],
                $documentNumber,
            ),
            'document_number_encrypted' => $documentNumber,
            'first_name_encrypted' => $firstName,
            'last_name_encrypted' => $lastName,
            'full_name_encrypted' => trim($firstName.' '.$lastName),
            'birth_date' => fake()->dateTimeBetween('-75 years', '-18 years')->format('Y-m-d'),
            'biological_sex' => fake()->randomElement([BiologicalSex::Male, BiologicalSex::Female]),
            'phone_encrypted' => '3'.fake()->numerify('#########'),
            'email_encrypted' => fake()->unique()->safeEmail(),
            'address_encrypted' => fake()->streetAddress(),
            'municipality_code' => '76622',
            'zone_code' => '01',
            'eps_code' => 'EPS010',
            'affiliation_regime' => AffiliationRegime::Contributivo,
            'vida_code' => null,
            'allergies_encrypted' => null,
            'habeas_data_accepted_at' => now(),
            'habeas_data_version' => 'v1.0',
        ];
    }
}
