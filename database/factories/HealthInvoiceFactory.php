<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DianInvoiceStatus;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\PayerContract;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HealthInvoice>
 */
class HealthInvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'uuid' => (string) Str::uuid(),
            'payer_contract_id' => PayerContract::factory(),
            'encounter_id' => ClinicalEncounter::factory(),
            'invoice_number' => 'CLIN'.fake()->unique()->numerify('#####'),
            'cufe' => null,
            'dian_status' => DianInvoiceStatus::Draft,
            'subtotal_amount' => '85000.00',
            'copay_amount' => '4500.00',
            'total_amount' => '85000.00',
            'paid_amount' => '4500.00',
            'xml_storage_path' => null,
            'issued_at' => now()->utc(),
            'due_radication_date' => now()->addDays(30)->toDateString(),
            'fluvia_document_id' => null,
        ];
    }
}
