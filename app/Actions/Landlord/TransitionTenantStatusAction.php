<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class TransitionTenantStatusAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    public function handle(
        Tenant $tenant,
        TenantStatus $targetStatus,
        ?User $actor = null,
        ?string $reason = null,
        bool $byBilling = false,
        string $source = 'user',
    ): Tenant {
        $cleanReason = trim((string) ($reason ?? ''));

        if (in_array($targetStatus, [TenantStatus::Suspended, TenantStatus::Archived], true) && $cleanReason === '') {
            throw ValidationException::withMessages([
                'status_reason' => 'Debe indicar un motivo explícito para suspender o archivar la clínica.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $targetStatus, $actor, $cleanReason, $byBilling, $source): Tenant {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $previousStatus = $locked->status;
            $now = now()->utc();

            $payload = [
                'status' => $targetStatus,
                'is_active' => $targetStatus->isActiveFlag(),
            ];

            if ($targetStatus === TenantStatus::Suspended) {
                $payload['suspended_at'] = $now;
                $payload['suspension_reason'] = $cleanReason;
                $payload['suspended_by_billing'] = $byBilling;
            } elseif ($targetStatus === TenantStatus::Archived) {
                $payload['archived_at'] = $now;
                $payload['suspension_reason'] = $cleanReason;
                $payload['suspended_by_billing'] = false;
            } else {
                $payload['suspended_at'] = null;
                $payload['suspension_reason'] = null;
                $payload['suspended_by_billing'] = false;
                $payload['archived_at'] = null;
            }

            $locked->update($payload);

            $subscription = $locked->currentSubscription()->lockForUpdate()->first();

            if ($subscription instanceof TenantSubscription) {
                if ($targetStatus === TenantStatus::Suspended && $byBilling) {
                    $subscription->update(['status' => SubscriptionStatus::Suspended]);
                } elseif ($targetStatus === TenantStatus::Archived) {
                    $subscription->update([
                        'status' => SubscriptionStatus::Cancelled,
                        'cancelled_at' => $now,
                    ]);
                } elseif ($targetStatus === TenantStatus::Active && in_array($subscription->status, [SubscriptionStatus::Suspended, SubscriptionStatus::PendingActivation, SubscriptionStatus::PastDue], true)) {
                    $subscription->update([
                        'status' => SubscriptionStatus::Active,
                        'grace_ends_at' => null,
                    ]);
                }
            }

            $auditAction = match ($targetStatus) {
                TenantStatus::Suspended => LandlordAuditAction::TenantSuspend,
                TenantStatus::Archived => LandlordAuditAction::TenantArchive,
                TenantStatus::Active, TenantStatus::Trial => LandlordAuditAction::TenantReactivate,
            };

            $this->auditLog->handle(
                action: $auditAction,
                auditable: $locked,
                actor: $actor,
                targetTenantId: $locked->id,
                metadata: [
                    'subdomain' => $locked->subdomain,
                    'from_status' => $previousStatus->value,
                    'to_status' => $targetStatus->value,
                    'by_billing' => $byBilling,
                    'reason' => $cleanReason !== '' ? $cleanReason : null,
                ],
                source: $source,
            );

            return $locked->refresh();
        });
    }
}
