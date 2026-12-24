<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\BillingMode;
use App\Enums\SaasInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Carbon\CarbonImmutable;

readonly class EvaluateSaasBillingLifecycleAction
{
    public function __construct(
        private EmitSaasInvoiceAction $emitInvoice,
        private TransitionTenantStatusAction $transitionStatus,
    ) {}

    /**
     * Evalúa el ciclo diario de facturación SaaS:
     * 1) Aplica downgrades programados al finalizar período,
     * 2) Emite facturas próximas al corte,
     * 3) Pasa facturas vencidas a past_due (ventana de gracia),
     * 4) Auto-suspende clientes cuya ventana de gracia expiró sin pago confirmado en Fluvia.
     *
     * @return array{invoices_emitted: int, entered_grace: int, auto_suspended: int, plans_switched: int}
     */
    public function handle(?CarbonImmutable $now = null): array
    {
        $reference = ($now ?? now()->utc())->utc();
        $connection = LandlordBillingConnection::activeFluvia();
        $emitDaysBefore = $connection instanceof LandlordBillingConnection ? $connection->emit_days_before_cutoff : 5;

        $invoicesEmitted = 0;
        $enteredGrace = 0;
        $autoSuspended = 0;
        $plansSwitched = 0;

        // 1. Aplicar cambios de plan programados (pending_plan_id) cuando venció current_period_end
        $pendingSwitchSubs = TenantSubscription::query()
            ->whereNotNull('pending_plan_id')
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $reference)
            ->get();

        foreach ($pendingSwitchSubs as $sub) {
            $newPlan = SaasPlan::query()->find($sub->pending_plan_id);

            if ($newPlan instanceof SaasPlan) {
                $newCycle = $sub->pending_billing_cycle ?? $sub->billing_cycle;
                $sub->update([
                    'saas_plan_id' => $newPlan->id,
                    'billing_cycle' => $newCycle,
                    'price_agreed_cop' => $sub->billing_mode === BillingMode::ManualCourtesy
                        ? '0.00'
                        : $newPlan->priceForCycle($newCycle),
                    'pending_plan_id' => null,
                    'pending_billing_cycle' => null,
                ]);
                $plansSwitched++;
            }
        }

        // 2. Emitir facturas próximas al corte para suscripciones Fluvia Auto
        $emitHorizon = $reference->addDays(max(0, $emitDaysBefore));
        $dueForEmission = TenantSubscription::query()
            ->with(['tenant', 'plan'])
            ->where('billing_mode', BillingMode::FluviaAuto->value)
            ->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value])
            ->whereNotNull('next_billing_at')
            ->where('next_billing_at', '<=', $emitHorizon)
            ->get();

        foreach ($dueForEmission as $sub) {
            $tenant = $sub->tenant;

            if (! $tenant instanceof Tenant || ! $tenant->status->allowsAccess() || $sub->next_billing_at === null) {
                continue;
            }

            $periodStart = $sub->next_billing_at->startOfDay();
            $idempotencyKey = sprintf('saas-inv-%d-%s', $sub->id, $periodStart->format('Y-m-d'));

            if (! SaasInvoice::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                $this->emitInvoice->handle(
                    tenant: $tenant,
                    actor: null,
                    periodStart: $periodStart,
                    customIdempotencyKey: $idempotencyKey,
                    source: 'scheduler',
                );
                $invoicesEmitted++;
            }
        }

        // 3. Marcar facturas vencidas e iniciar ventana de gracia (past_due)
        $overdueInvoices = SaasInvoice::query()
            ->with(['subscription.plan'])
            ->whereIn('status', [SaasInvoiceStatus::Issued->value, SaasInvoiceStatus::PartiallyPaid->value])
            ->whereDate('due_date', '<', $reference->toDateString())
            ->get();

        foreach ($overdueInvoices as $invoice) {
            $invoice->update(['status' => SaasInvoiceStatus::Overdue]);
            $sub = $invoice->subscription;

            if ($sub instanceof TenantSubscription && $sub->billing_mode === BillingMode::FluviaAuto) {
                $graceDays = $sub->effectiveGraceDays();
                $graceEnds = $invoice->due_date->endOfDay()->utc()->addDays($graceDays);

                if ($sub->status !== SubscriptionStatus::PastDue && $sub->status !== SubscriptionStatus::Suspended) {
                    $sub->update([
                        'status' => SubscriptionStatus::PastDue,
                        'grace_ends_at' => $graceEnds,
                    ]);
                    $enteredGrace++;
                } elseif ($sub->grace_ends_at === null) {
                    $sub->update(['grace_ends_at' => $graceEnds]);
                }
            }
        }

        // 4. Auto-suspender clínicas cuya ventana de gracia expiró sin pago confirmado
        $expiredGraceSubs = TenantSubscription::query()
            ->with('tenant')
            ->where('billing_mode', BillingMode::FluviaAuto->value)
            ->where('auto_suspend', true)
            ->where('status', SubscriptionStatus::PastDue->value)
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<', $reference)
            ->get();

        foreach ($expiredGraceSubs as $sub) {
            $tenant = $sub->tenant;

            if (! $tenant instanceof Tenant || ! $tenant->status->allowsAccess()) {
                continue;
            }

            $overdueInvoice = SaasInvoice::query()
                ->where('tenant_subscription_id', $sub->id)
                ->where('status', SaasInvoiceStatus::Overdue->value)
                ->latest('due_date')
                ->first();

            if (! $overdueInvoice instanceof SaasInvoice) {
                continue;
            }

            $this->transitionStatus->handle(
                tenant: $tenant,
                targetStatus: TenantStatus::Suspended,
                actor: null,
                reason: sprintf(
                    'Suspensión automática por mora vencida (Factura %s · venció %s)',
                    $overdueInvoice->invoice_number ?? $overdueInvoice->uuid,
                    $overdueInvoice->due_date->toDateString(),
                ),
                byBilling: true,
                source: 'scheduler',
            );

            $autoSuspended++;
        }

        return [
            'invoices_emitted' => $invoicesEmitted,
            'entered_grace' => $enteredGrace,
            'auto_suspended' => $autoSuspended,
            'plans_switched' => $plansSwitched,
        ];
    }
}
