<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ErpConnection;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class SaveErpConnectionAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     base_url: string,
     *     tenant_host: string,
     *     api_token?: string|null,
     *     webhook_secret?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function handle(array $data, User $actor): ErpConnection
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No hay clínica activa en contexto para configurar la conexión con Fluvia ERP.');
        }

        return DB::transaction(function () use ($data, $actor, $tenantId): ErpConnection {
            $existing = ErpConnection::query()->lockForUpdate()->first();

            $payload = [
                'tenant_id' => $tenantId,
                'base_url' => rtrim(trim($data['base_url']), '/'),
                'tenant_host' => strtolower(trim($data['tenant_host'])),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            $rawApiToken = trim((string) ($data['api_token'] ?? ''));

            if ($rawApiToken !== '') {
                $payload['api_token_encrypted'] = $rawApiToken;
            }

            $rawWebhookSecret = trim((string) ($data['webhook_secret'] ?? ''));

            if ($rawWebhookSecret !== '') {
                $payload['webhook_secret_encrypted'] = $rawWebhookSecret;
            }

            if ($existing instanceof ErpConnection) {
                $existing->update($payload);
                $connection = $existing;
                $action = AuditAction::Update;
            } else {
                $connection = ErpConnection::query()->create($payload);
                $action = AuditAction::Create;
            }

            // Cero credenciales en auditoría
            $this->auditLog->handle(
                action: $action,
                auditable: $connection,
                actor: $actor,
                metadata: [
                    'provider' => 'fluvia_erp',
                    'tenant_host' => $connection->tenant_host,
                    'is_active' => $connection->is_active,
                    'token_rotated' => $rawApiToken !== '',
                    'webhook_secret_rotated' => $rawWebhookSecret !== '',
                ],
                tenantId: $tenantId,
            );

            return $connection->refresh();
        });
    }
}
