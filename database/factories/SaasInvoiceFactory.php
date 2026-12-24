<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SaasInvoiceStatus;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SaasInvoice>
 */
class SaasInvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now()->utc();

        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'tenant_subscription_id' => TenantSubscription::factory(),
            'saas_plan_id' => SaasPlan::factory(),
            'idempotency_key' => 'saas-inv-'.Str::random(12),
            'fluvia_invoice_id' => 'flv-inv-'.fake()->unique()->numerify('######'),
            'invoice_number' => 'FV-SAAS-'.fake()->unique()->numerify('####'),
            'period_start' => $now->startOfMonth()->toDateString(),
            'period_end' => $now->endOfMonth()->toDateString(),
            'issued_at' => $now,
            'due_date' => $now->addDays(5)->toDateString(),
            'subtotal_cop' => '490000.00',
            'tax_cop' => '0.00',
            'total_cop' => '490000.00',
            'paid_cop' => '0.00',
            'status' => SaasInvoiceStatus::Issued,
            'paid_at' => null,
            'fluvia_payment_reference' => null,
            'fluvia_pdf_url' => null,
            'sync_status' => 'synced',
            'sync_error' => null,
        ];
    }
}
