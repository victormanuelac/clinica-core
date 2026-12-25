<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Enums\SaasInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

readonly class RecordSaasInvoicePaymentAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Registra pago total o abono sobre una factura SaaS.
     * Si el pago completa el total, avanza la suscripción y activa/reactiva el Tenant automáticamente
     * (respetando suspensiones administrativas manuales donde suspended_by_billing === false).
     */
    public function handle(
        SaasInvoice $invoice,
        ?float $paidAmount = null,
        bool $markFullPaid = true,
        ?string $paymentReference = null,
        ?User $actor = null,
        string $source = 'fluvia_webhook',
    ): SaasInvoice {
        return DB::transaction(function () use ($invoice, $paidAmount, $markFullPaid, $paymentReference, $actor, $source): SaasInvoice {
            $locked = SaasInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === SaasInvoiceStatus::Voided) {
                return $locked;
            }

            $total = (float) $locked->total_cop;
            $newPaid = $markFullPaid
                ? $total
                // Fluvia informa siempre el total pagado ACUMULADO (webhook y /estado): nunca se suma al valor local.
                : min($total, max((float) $locked->paid_cop, (float) ($paidAmount ?? 0.0)));

            $isFullyPaid = $newPaid >= $total;
            $now = now()->utc();

            $locked->update([
                'paid_cop' => number_format($newPaid, 2, '.', ''),
                'status' => $isFullyPaid ? SaasInvoiceStatus::Paid : SaasInvoiceStatus::PartiallyPaid,
                'paid_at' => $isFullyPaid ? ($locked->paid_at ?? $now) : $locked->paid_at,
                'fluvia_payment_reference' => $paymentReference !== null && trim($paymentReference) !== ''
                    ? trim($paymentReference)
                    : $locked->fluvia_payment_reference,
            ]);

            $tenantReactivated = false;

            if ($isFullyPaid) {
                $subscription = TenantSubscription::query()
                    ->lockForUpdate()
                    ->find($locked->tenant_subscription_id);

                if ($subscription instanceof TenantSubscription) {
                    $periodEnd = $locked->period_end->endOfDay()->utc();
                    $nextBilling = $periodEnd->greaterThan($subscription->next_billing_at ?? $now->subDay())
                        ? $periodEnd
                        : $subscription->next_billing_at;

                    $subscription->update([
                        'status' => SubscriptionStatus::Active,
                        'current_period_start' => $locked->period_start->startOfDay()->utc(),
                        'current_period_end' => $periodEnd,
                        'next_billing_at' => $nextBilling,
                        'grace_ends_at' => null,
                    ]);
                }

                $tenant = Tenant::query()->lockForUpdate()->find($locked->tenant_id);

                if ($tenant instanceof Tenant) {
                    $shouldActivate = match ($tenant->status) {
                        TenantStatus::Trial => true,
                        TenantStatus::Suspended => $tenant->suspended_by_billing,
                        default => false,
                    };

                    if ($shouldActivate) {
                        $tenant->update([
                            'status' => TenantStatus::Active,
                            'is_active' => true,
                            'suspended_by_billing' => false,
                            'suspended_at' => null,
                            'suspension_reason' => null,
                        ]);
                        $tenantReactivated = true;
                    }
                }
            }

            $this->auditLog->handle(
                action: LandlordAuditAction::SaasInvoicePaid,
                auditable: $locked,
                actor: $actor,
                targetTenantId: $locked->tenant_id,
                metadata: [
                    'invoice_number' => $locked->invoice_number,
                    'paid_cop' => $locked->paid_cop,
                    'total_cop' => $locked->total_cop,
                    'status' => $locked->status->value,
                    'tenant_activated_or_reactivated' => $tenantReactivated,
                    'payment_reference' => $locked->fluvia_payment_reference,
                ],
                source: $source,
            );

            return $locked->refresh();
        });
    }

    public function markVoided(SaasInvoice $invoice, ?User $actor = null, string $source = 'fluvia_webhook'): SaasInvoice
    {
        return DB::transaction(function () use ($invoice, $actor, $source): SaasInvoice {
            $locked = SaasInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $locked->update([
                'status' => SaasInvoiceStatus::Voided,
            ]);

            $hasOtherOverdue = SaasInvoice::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('id', '!=', $locked->id)
                ->where('status', SaasInvoiceStatus::Overdue->value)
                ->exists();

            if (! $hasOtherOverdue) {
                $tenant = Tenant::query()->lockForUpdate()->find($locked->tenant_id);

                if ($tenant instanceof Tenant && $tenant->status === TenantStatus::Suspended && $tenant->suspended_by_billing) {
                    $tenant->update([
                        'status' => TenantStatus::Active,
                        'is_active' => true,
                        'suspended_by_billing' => false,
                        'suspended_at' => null,
                        'suspension_reason' => null,
                    ]);
                }
            }

            $this->auditLog->handle(
                action: LandlordAuditAction::SaasInvoiceVoided,
                auditable: $locked,
                actor: $actor,
                targetTenantId: $locked->tenant_id,
                metadata: [
                    'invoice_number' => $locked->invoice_number,
                ],
                source: $source,
            );

            return $locked->refresh();
        });
    }
}
