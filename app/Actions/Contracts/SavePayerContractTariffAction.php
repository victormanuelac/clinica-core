<?php

declare(strict_types=1);

namespace App\Actions\Contracts;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\PayerContract;
use App\Models\PayerContractTariff;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SavePayerContractTariffAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     cups_code: string,
     *     tariff_scheme: string,
     *     unit_value: string|int|float,
     *     is_active?: bool,
     * }  $data
     */
    public function handle(PayerContract $contract, array $data, User $actor): PayerContractTariff
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $contract->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para gestionar tarifas del contrato.');
        }

        $cupsCode = strtoupper(trim($data['cups_code']));
        $scheme = strtolower(trim($data['tariff_scheme']));
        $unitValue = (float) $data['unit_value'];

        if ($cupsCode === '' || $unitValue < 0.0) {
            throw ValidationException::withMessages([
                'tariff_cups_code' => 'El código CUPS y el valor tarifario válido son obligatorios.',
            ]);
        }

        if (! in_array($scheme, ['soat', 'iss', 'convenio', 'particular'], true)) {
            throw ValidationException::withMessages([
                'tariff_scheme' => 'El esquema tarifario debe ser SOAT, ISS, Convenio o Particular.',
            ]);
        }

        return DB::transaction(function () use ($contract, $tenantId, $cupsCode, $scheme, $unitValue, $data, $actor): PayerContractTariff {
            $tariff = PayerContractTariff::query()->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'payer_contract_id' => $contract->id,
                    'cups_code' => $cupsCode,
                ],
                [
                    'tariff_scheme' => $scheme,
                    'unit_value' => number_format($unitValue, 2, '.', ''),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ],
            );

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $tariff,
                actor: $actor,
                metadata: [
                    'payer_contract_id' => $contract->id,
                    'cucon_code' => $contract->cucon_code,
                    'cups_code' => $cupsCode,
                    'tariff_scheme' => $scheme,
                    'unit_value' => $tariff->unit_value,
                ],
                tenantId: $tenantId,
            );

            return $tariff->refresh();
        });
    }
}
