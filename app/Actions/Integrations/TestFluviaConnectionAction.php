<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Models\ErpConnection;
use App\Support\Tenancy\TenantContext;
use RuntimeException;
use Throwable;

readonly class TestFluviaConnectionAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private FluviaClientInterface $fluviaClient,
    ) {}

    /**
     * @return array{ok: bool, cash_shift_open: bool, cash_register_name: string|null, message: string}
     */
    public function handle(): array
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            throw new RuntimeException('No hay clínica activa para verificar Fluvia ERP.');
        }

        $connection = ErpConnection::query()->first();

        if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
            return [
                'ok' => false,
                'cash_shift_open' => false,
                'cash_register_name' => null,
                'message' => 'Conexión Fluvia ERP inactiva o sin credenciales configuradas.',
            ];
        }

        try {
            $shift = $this->fluviaClient->getActiveCashShift($connection);
            $isOpen = $shift !== null;

            $connection->update([
                'last_verified_at' => now()->utc(),
                'cash_shift_open' => $isOpen,
            ]);

            return [
                'ok' => true,
                'cash_shift_open' => $isOpen,
                'cash_register_name' => $isOpen ? $shift['cash_register_name'] : null,
                'message' => $isOpen
                    ? sprintf('Conexión API v1 Fluvia OK · Turno activo: %s.', $shift['cash_register_name'])
                    : 'Conexión OK, pero no hay turno de caja abierto en Fluvia ERP.',
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'cash_shift_open' => $connection->cash_shift_open,
                'cash_register_name' => null,
                'message' => 'No se pudo contactar la API v1 de Fluvia ERP. La operación clínica continúa sin bloqueo.',
            ];
        }
    }
}
