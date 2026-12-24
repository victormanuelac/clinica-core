<?php

declare(strict_types=1);

namespace App\Actions\Contracts;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\PaymentModality;
use App\Models\PayerContract;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SavePayerContractAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     payer_nit: string,
     *     payer_name: string,
     *     payer_code_eps?: string|null,
     *     cucon_code: string,
     *     payment_modality: string|PaymentModality,
     *     valid_from: string,
     *     valid_until?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function handle(array $data, User $actor, ?PayerContract $existing = null): PayerContract
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || ($existing instanceof PayerContract && $existing->tenant_id !== $tenantId)) {
            throw new RuntimeException('No hay clínica activa en contexto para guardar el contrato.');
        }

        $cucon = strtoupper(trim($data['cucon_code']));

        return DB::transaction(function () use ($data, $actor, $existing, $tenantId, $cucon): PayerContract {
            $duplicateExists = PayerContract::query()
                ->where('cucon_code', $cucon)
                ->when($existing !== null, fn ($query) => $query->whereKeyNot($existing->id))
                ->lockForUpdate()
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'cucon_code' => 'Ya existe un contrato registrado con este código CUCON en la clínica.',
                ]);
            }

            $payload = [
                'tenant_id' => $tenantId,
                'payer_nit' => trim($data['payer_nit']),
                'payer_name' => trim($data['payer_name']),
                'payer_code_eps' => isset($data['payer_code_eps']) && $data['payer_code_eps'] !== ''
                    ? strtoupper(trim($data['payer_code_eps']))
                    : null,
                'cucon_code' => $cucon,
                'payment_modality' => $data['payment_modality'] instanceof PaymentModality
                    ? $data['payment_modality']
                    : PaymentModality::from($data['payment_modality']),
                'valid_from' => $data['valid_from'],
                'valid_until' => ($data['valid_until'] ?? '') !== '' ? $data['valid_until'] : null,
                'is_active' => $data['is_active'] ?? true,
            ];

            if ($existing instanceof PayerContract) {
                $existing->update($payload);
                $contract = $existing;
                $auditAction = AuditAction::Update;
            } else {
                $contract = PayerContract::query()->create($payload);
                $auditAction = AuditAction::Create;
            }

            $this->auditLog->handle(
                action: $auditAction,
                auditable: $contract,
                actor: $actor,
                metadata: ['cucon_code' => $contract->cucon_code],
                tenantId: $tenantId,
            );

            return $contract;
        });
    }
}
