<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Enums\SaasInvoiceStatus;
use App\Jobs\Landlord\EmitSaasInvoiceToFluviaJob;
use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class EmitSaasInvoiceAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    public function handle(
        Tenant $tenant,
        ?User $actor = null,
        ?CarbonImmutable $periodStart = null,
        ?CarbonImmutable $periodEnd = null,
        ?string $customIdempotencyKey = null,
        string $source = 'user',
    ): SaasInvoice {
        $subscription = $tenant->currentSubscription()->with('plan')->first();

        if (! $subscription instanceof TenantSubscription || $subscription->plan === null) {
            throw ValidationException::withMessages([
                'subscription' => 'La clínica no tiene un plan SaaS activo asignado para emitir factura.',
            ]);
        }

        $connection = LandlordBillingConnection::activeFluvia();
        $paymentDays = $connection instanceof LandlordBillingConnection ? $connection->default_payment_days : 5;

        $start = ($periodStart ?? now()->utc())->startOfDay();
        $end = ($periodEnd ?? $start->addMonths($subscription->billing_cycle->months())->subDay())->startOfDay();
        $dueDate = $start->addDays(max(1, $paymentDays));

        $idempotencyKey = $customIdempotencyKey !== null && trim($customIdempotencyKey) !== ''
            ? trim($customIdempotencyKey)
            : sprintf('saas-inv-%d-%s', $subscription->id, $start->format('Y-m-d'));

        return DB::transaction(function () use (
            $tenant,
            $subscription,
            $actor,
            $start,
            $end,
            $dueDate,
            $idempotencyKey,
            $source,
        ): SaasInvoice {
            $existing = SaasInvoice::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof SaasInvoice) {
                return $existing;
            }

            $subtotal = number_format(max(0.0, (float) $subscription->price_agreed_cop), 2, '.', '');

            $invoice = SaasInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'tenant_subscription_id' => $subscription->id,
                'saas_plan_id' => $subscription->saas_plan_id,
                'idempotency_key' => $idempotencyKey,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'issued_at' => now()->utc(),
                'due_date' => $dueDate->toDateString(),
                'subtotal_cop' => $subtotal,
                'tax_cop' => '0.00',
                'total_cop' => $subtotal,
                'paid_cop' => '0.00',
                'status' => SaasInvoiceStatus::Issued,
                'sync_status' => 'pending',
            ]);

            $this->auditLog->handle(
                action: LandlordAuditAction::SaasInvoiceEmit,
                auditable: $invoice,
                actor: $actor,
                targetTenantId: $tenant->id,
                metadata: [
                    'subdomain' => $tenant->subdomain,
                    'idempotency_key' => $idempotencyKey,
                    'total_cop' => $invoice->total_cop,
                    'due_date' => $dueDate->toDateString(),
                ],
                source: $source,
            );

            EmitSaasInvoiceToFluviaJob::dispatch($invoice->id)->afterCommit();

            return $invoice;
        });
    }
}
