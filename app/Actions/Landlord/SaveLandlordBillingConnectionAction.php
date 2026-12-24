<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\LandlordBillingConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

readonly class SaveLandlordBillingConnectionAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     base_url: string,
     *     tenant_host: string,
     *     api_token?: string|null,
     *     webhook_secret?: string|null,
     *     emit_days_before_cutoff?: int,
     *     default_payment_days?: int,
     *     is_active?: bool,
     * }  $data
     */
    public function handle(array $data, User $actor): LandlordBillingConnection
    {
        return DB::transaction(function () use ($data, $actor): LandlordBillingConnection {
            $existing = LandlordBillingConnection::query()
                ->where('provider', 'fluvia_saas')
                ->lockForUpdate()
                ->first();

            $payload = [
                'provider' => 'fluvia_saas',
                'base_url' => rtrim(trim($data['base_url']), '/'),
                'tenant_host' => trim($data['tenant_host']),
                'emit_days_before_cutoff' => max(0, (int) ($data['emit_days_before_cutoff'] ?? 5)),
                'default_payment_days' => max(1, (int) ($data['default_payment_days'] ?? 5)),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            $token = trim((string) ($data['api_token'] ?? ''));
            $secret = trim((string) ($data['webhook_secret'] ?? ''));

            if ($token !== '') {
                $payload['api_token_encrypted'] = $token;
            }

            if ($secret !== '') {
                $payload['webhook_secret_encrypted'] = $secret;
            }

            if ($existing instanceof LandlordBillingConnection) {
                $existing->update($payload);
                $connection = $existing->refresh();
            } else {
                $connection = LandlordBillingConnection::query()->create($payload);
            }

            $this->auditLog->handle(
                action: LandlordAuditAction::BillingConnectionSave,
                auditable: $connection,
                actor: $actor,
                metadata: [
                    'provider' => $connection->provider,
                    'tenant_host' => $connection->tenant_host,
                    'is_active' => $connection->is_active,
                    'token_updated' => $token !== '',
                    'webhook_secret_updated' => $secret !== '',
                ],
            );

            return $connection;
        });
    }
}
