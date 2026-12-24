<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SaasPlan;
use Illuminate\Database\Seeder;

class SaasPlansSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name' => 'Plan Inicial (Consultorio)',
                'description' => 'Consultorios independientes con agenda visual, historia clínica inmutable y fórmulas con QR.',
                'price_monthly_cop' => '189000.00',
                'price_quarterly_cop' => '539000.00',
                'price_yearly_cop' => '1920000.00',
                'currency' => 'COP',
                'fluvia_item_code_monthly' => 'SKU-CLIN-STARTER-M',
                'fluvia_item_code_yearly' => 'SKU-CLIN-STARTER-Y',
                'trial_days' => 14,
                'grace_days' => 5,
                'max_users' => 5,
                'max_professionals' => 2,
                'max_consulting_rooms' => 2,
                'max_monthly_encounters' => null,
                'feature_flags' => [
                    'agenda_hce' => true,
                    'patients_pdf_qr' => true,
                    'rips_muv' => false,
                    'visiting_specialists' => false,
                    'google_calendar' => true,
                    'fluvia_clinic_erp' => false,
                    'telemedicine' => true,
                    'audit_export' => false,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 1,
            ],
            [
                'code' => 'clinic',
                'name' => 'Plan Clínica',
                'description' => 'IPS pequeñas y medianas con FEV-RIPS 2026, MUV/CUV, contratos CUCON y Google Calendar.',
                'price_monthly_cop' => '320000.00',
                'price_quarterly_cop' => '912000.00',
                'price_yearly_cop' => '3260000.00',
                'currency' => 'COP',
                'fluvia_item_code_monthly' => 'SKU-CLIN-CLINIC-M',
                'fluvia_item_code_yearly' => 'SKU-CLIN-CLINIC-Y',
                'trial_days' => 14,
                'grace_days' => 7,
                'max_users' => 15,
                'max_professionals' => 8,
                'max_consulting_rooms' => 5,
                'max_monthly_encounters' => null,
                'feature_flags' => [
                    'agenda_hce' => true,
                    'patients_pdf_qr' => true,
                    'rips_muv' => true,
                    'visiting_specialists' => false,
                    'google_calendar' => true,
                    'fluvia_clinic_erp' => false,
                    'telemedicine' => true,
                    'audit_export' => false,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 2,
            ],
            [
                'code' => 'pro',
                'name' => 'Plan Profesional (IPS)',
                'description' => 'Operación ambulatoria integral con FEV-RIPS 2026, especialistas visitantes e integración Fluvia ERP.',
                'price_monthly_cop' => '490000.00',
                'price_quarterly_cop' => '1395000.00',
                'price_yearly_cop' => '4990000.00',
                'currency' => 'COP',
                'fluvia_item_code_monthly' => 'SKU-CLIN-PRO-M',
                'fluvia_item_code_yearly' => 'SKU-CLIN-PRO-Y',
                'trial_days' => 14,
                'grace_days' => 7,
                'max_users' => 30,
                'max_professionals' => 15,
                'max_consulting_rooms' => 10,
                'max_monthly_encounters' => null,
                'feature_flags' => [
                    'agenda_hce' => true,
                    'patients_pdf_qr' => true,
                    'rips_muv' => true,
                    'visiting_specialists' => true,
                    'google_calendar' => true,
                    'fluvia_clinic_erp' => true,
                    'telemedicine' => true,
                    'audit_export' => true,
                ],
                'is_active' => true,
                'is_featured' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Plan Enterprise (Red IPS)',
                'description' => 'Cupos ilimitados, overrides personalizados, auditoría avanzada y acompañamiento prioritario.',
                'price_monthly_cop' => '1150000.00',
                'price_quarterly_cop' => '3275000.00',
                'price_yearly_cop' => '11700000.00',
                'currency' => 'COP',
                'fluvia_item_code_monthly' => 'SKU-CLIN-ENT-M',
                'fluvia_item_code_yearly' => 'SKU-CLIN-ENT-Y',
                'trial_days' => 30,
                'grace_days' => 15,
                'max_users' => null,
                'max_professionals' => null,
                'max_consulting_rooms' => null,
                'max_monthly_encounters' => null,
                'feature_flags' => [
                    'agenda_hce' => true,
                    'patients_pdf_qr' => true,
                    'rips_muv' => true,
                    'visiting_specialists' => true,
                    'google_calendar' => true,
                    'fluvia_clinic_erp' => true,
                    'telemedicine' => true,
                    'audit_export' => true,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $plan) {
            SaasPlan::query()->updateOrCreate(
                ['code' => $plan['code']],
                $plan,
            );
        }
    }
}
