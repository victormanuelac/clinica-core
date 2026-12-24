<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\SaasPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

readonly class ToggleSaasPlanStatusAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    public function handle(SaasPlan $plan, User $actor): SaasPlan
    {
        return DB::transaction(function () use ($plan, $actor): SaasPlan {
            $locked = SaasPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $locked->is_active = ! $locked->is_active;
            $locked->save();

            $this->auditLog->handle(
                action: LandlordAuditAction::PlanToggle,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'code' => $locked->code,
                    'is_active' => $locked->is_active,
                ],
            );

            return $locked->refresh();
        });
    }
}
