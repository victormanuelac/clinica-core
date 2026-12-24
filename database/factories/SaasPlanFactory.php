<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SaasPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaasPlan>
 */
class SaasPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'plan-'.fake()->unique()->lexify('????');

        return [
            'code' => $code,
            'name' => 'Plan '.ucfirst(fake()->word()),
            'description' => 'Plan SaaS para operación ambulatoria.',
            'price_monthly_cop' => '490000.00',
            'price_quarterly_cop' => '1395000.00',
            'price_yearly_cop' => '4990000.00',
            'currency' => 'COP',
            'fluvia_item_code_monthly' => 'SKU-'.strtoupper($code).'-M',
            'fluvia_item_code_yearly' => 'SKU-'.strtoupper($code).'-Y',
            'trial_days' => 14,
            'grace_days' => 7,
            'max_users' => 25,
            'max_professionals' => 12,
            'max_consulting_rooms' => 8,
            'max_monthly_encounters' => null,
            'feature_flags' => [
                'agenda_hce' => true,
                'patients_pdf_qr' => true,
                'rips_muv' => true,
                'visiting_specialists' => true,
                'google_calendar' => true,
                'fluvia_clinic_erp' => true,
                'telemedicine' => true,
                'audit_export' => false,
            ],
            'is_active' => true,
            'is_featured' => false,
            'sort_order' => 10,
        ];
    }
}
