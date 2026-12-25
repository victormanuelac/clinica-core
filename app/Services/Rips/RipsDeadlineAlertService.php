<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\ClinicRole;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\HealthInvoice;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RipsDeadlineAlertNotification;
use App\Support\Rips\ColombianBusinessCalendar;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

readonly class RipsDeadlineAlertService
{
    public function __construct(
        private TenantContext $tenantContext,
        private ColombianBusinessCalendar $calendar,
    ) {}

    /**
     * Evalúa las facturas y transmisiones sin CUV de un tenant y retorna los ítems en alerta (amarillo, naranja o rojo).
     *
     * @return array{
     *     yellow: array<int, array{invoice_number: string, cucon_code: string|null, due_date: string, tier: string, label: string}>,
     *     orange: array<int, array{invoice_number: string, cucon_code: string|null, due_date: string, tier: string, label: string}>,
     *     red: array<int, array{invoice_number: string, cucon_code: string|null, due_date: string, tier: string, label: string}>,
     * }
     */
    public function evaluateForTenant(Tenant $tenant, ?CarbonImmutable $referenceDate = null): array
    {
        return $this->tenantContext->runForTenant($tenant, function () use ($referenceDate): array {
            $grouped = [
                'yellow' => [],
                'orange' => [],
                'red' => [],
            ];

            $invoices = HealthInvoice::query()
                ->with(['payerContract', 'ripsTransmissions'])
                ->whereNotNull('due_radication_date')
                ->get();

            foreach ($invoices as $invoice) {
                $hasValidatedCuv = $invoice->ripsTransmissions
                    ->contains(static fn (RipsTransmission $t): bool => $t->muv_status === MuvStatus::Validated && $t->cuv_code !== null);

                if ($hasValidatedCuv || $invoice->due_radication_date === null) {
                    continue;
                }

                $status = $this->calendar->semaphoreStatus($invoice->due_radication_date, $referenceDate);
                $tier = $status['tier'];

                if (! isset($grouped[$tier])) {
                    continue;
                }

                $grouped[$tier][] = [
                    'invoice_number' => $invoice->invoice_number,
                    'cucon_code' => $invoice->payerContract?->cucon_code,
                    'due_date' => $invoice->due_radication_date->toDateString(),
                    'tier' => $tier,
                    'label' => $status['label'],
                ];
            }

            $standaloneTransmissions = RipsTransmission::query()
                ->with(['encounter.payerContract'])
                ->whereNull('health_invoice_id')
                ->where('operation_type', RipsOperationType::RipsSinFactura->value)
                ->where('muv_status', '!=', MuvStatus::Superseded->value)
                ->where(function ($query): void {
                    $query->where('muv_status', '!=', MuvStatus::Validated->value)
                        ->orWhereNull('cuv_code');
                })
                ->get();

            foreach ($standaloneTransmissions as $transmission) {
                $encounter = $transmission->encounter;
                $originDate = $encounter->closed_at
                    ?? $encounter->opened_at
                    ?? ($transmission->created_at !== null ? CarbonImmutable::instance($transmission->created_at) : null);

                if (! $originDate instanceof CarbonImmutable) {
                    continue;
                }

                $dueDate = $this->calendar->addBusinessDays($originDate);
                $status = $this->calendar->semaphoreStatus($dueDate, $referenceDate);
                $tier = $status['tier'];

                if (! isset($grouped[$tier])) {
                    continue;
                }

                $grouped[$tier][] = [
                    'invoice_number' => 'RIPS-SF '.$encounter->encounter_number,
                    'cucon_code' => $encounter->payerContract?->cucon_code,
                    'due_date' => $dueDate->toDateString(),
                    'tier' => $tier,
                    'label' => $status['label'],
                ];
            }

            return $grouped;
        });
    }

    /**
     * Resumen urgente (naranja + rojo) para escalamiento en la parte superior del dashboard clínico.
     *
     * @return array{
     *     urgent_count: int,
     *     red_count: int,
     *     orange_count: int,
     *     items: array<int, array{invoice_number: string, cucon_code: string|null, due_date: string, tier: string, label: string}>,
     * }
     */
    public function urgentSummaryForActiveTenant(): array
    {
        $tenant = $this->tenantContext->get();

        if (! $tenant instanceof Tenant) {
            return ['urgent_count' => 0, 'red_count' => 0, 'orange_count' => 0, 'items' => []];
        }

        $grouped = $this->evaluateForTenant($tenant);
        $urgent = [...$grouped['red'], ...$grouped['orange']];

        return [
            'urgent_count' => count($urgent),
            'red_count' => count($grouped['red']),
            'orange_count' => count($grouped['orange']),
            'items' => array_slice($urgent, 0, 5),
        ];
    }

    /**
     * Despacha correos diarios de escalamiento según docs/04 §6 (amarillo -> facturador; naranja/rojo -> admin IPS + facturador).
     *
     * @return array{tenants_checked: int, notifications_sent: int, urgent_invoices: int}
     */
    public function dispatchDailyAlerts(?CarbonImmutable $referenceDate = null): array
    {
        $tenants = Tenant::query()->active()->get();
        $notificationsSent = 0;
        $urgentInvoices = 0;

        foreach ($tenants as $tenant) {
            $grouped = $this->evaluateForTenant($tenant, $referenceDate);
            $urgentItems = [...$grouped['red'], ...$grouped['orange']];
            $allAlertItems = [...$urgentItems, ...$grouped['yellow']];
            $urgentInvoices += count($urgentItems);

            if ($allAlertItems === []) {
                continue;
            }

            $this->tenantContext->runForTenant($tenant, function () use ($tenant, $grouped, $urgentItems, $allAlertItems, &$notificationsSent): void {
                $activeUsers = $tenant->users()
                    ->wherePivot('is_active', true)
                    ->get();

                $billers = $activeUsers->filter(static fn (User $u): bool => $u->hasRole(ClinicRole::Facturador->value));
                $admins = $activeUsers->filter(static fn (User $u): bool => $u->hasRole(ClinicRole::AdminIps->value));

                if ($billers->isNotEmpty()) {
                    $highestBillerTier = $grouped['red'] !== []
                        ? 'red'
                        : ($grouped['orange'] !== [] ? 'orange' : 'yellow');

                    Notification::send($billers, new RipsDeadlineAlertNotification(
                        clinicName: $tenant->name,
                        highestTier: $highestBillerTier,
                        items: $allAlertItems,
                    ));
                    $notificationsSent += $billers->count();
                }

                if ($urgentItems !== [] && $admins->isNotEmpty()) {
                    $highestAdminTier = $grouped['red'] !== [] ? 'red' : 'orange';
                    $nonDuplicateAdmins = $admins->reject(static fn (User $u): bool => $billers->contains('id', $u->id));

                    if ($nonDuplicateAdmins->isNotEmpty()) {
                        Notification::send($nonDuplicateAdmins, new RipsDeadlineAlertNotification(
                            clinicName: $tenant->name,
                            highestTier: $highestAdminTier,
                            items: $urgentItems,
                        ));
                        $notificationsSent += $nonDuplicateAdmins->count();
                    }
                }
            });
        }

        return [
            'tenants_checked' => $tenants->count(),
            'notifications_sent' => $notificationsSent,
            'urgent_invoices' => $urgentInvoices,
        ];
    }
}
