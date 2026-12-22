<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Jobs\Integrations\SyncReceiptToFluviaJob;
use App\Models\Appointment;
use App\Models\ErpConnection;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class DispatchAppointmentReceiptToFluviaAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(
        Appointment $appointment,
        string $paymentMethod,
        User $actor,
        ?float $amount = null,
    ): Appointment {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $appointment->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para registrar recaudo.');
        }

        $connection = ErpConnection::query()->first();

        if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
            throw new RuntimeException('La integración con Fluvia ERP no está activa en esta clínica.');
        }

        $updated = DB::transaction(function () use ($tenant, $appointment, $paymentMethod, $actor, $amount): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($amount !== null && $amount > 0.0) {
                $locked->update([
                    'copay_amount' => number_format($amount, 2, '.', ''),
                ]);
            }

            if ((float) $locked->copay_amount <= 0.0) {
                throw new RuntimeException('El valor del copago o consulta particular debe ser mayor a cero para cobrar en Fluvia.');
            }

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'appointment_code' => $locked->appointment_code,
                    'copay_amount' => $locked->copay_amount,
                    'payment_method' => $paymentMethod,
                ],
                tenantId: $tenant->id,
            );

            return $locked->refresh();
        });

        SyncReceiptToFluviaJob::dispatch(
            $tenant->id,
            $updated->id,
            $paymentMethod,
            'rcpt-'.$updated->appointment_code,
        );

        return $updated;
    }
}
