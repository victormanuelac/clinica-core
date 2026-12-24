<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class TenantQuotaService
{
    /**
     * Resuelve los cupos efectivos (plan + overrides) y el uso actual sin consultar PHI.
     *
     * @return array{
     *     users: array{used: int, limit: int|null, exceeded: bool},
     *     professionals: array{used: int, limit: int|null, exceeded: bool},
     *     consulting_rooms: array{used: int, limit: int|null, exceeded: bool},
     * }
     */
    public function summaryForTenant(Tenant $tenant): array
    {
        $subscription = $tenant->currentSubscription()->with('plan')->first();
        $plan = $subscription instanceof TenantSubscription ? $subscription->plan : null;
        $overrides = $subscription instanceof TenantSubscription ? ($subscription->quota_overrides ?? []) : [];

        $usersLimit = $this->resolveLimit('max_users', $plan, $overrides);
        $professionalsLimit = $this->resolveLimit('max_professionals', $plan, $overrides);
        $roomsLimit = $this->resolveLimit('max_consulting_rooms', $plan, $overrides);

        $usersUsed = (int) DB::table('tenant_user')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->count();

        $professionalsUsed = (int) DB::table('professionals')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->count();

        $roomsUsed = (int) DB::table('consulting_rooms')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->count();

        return [
            'users' => [
                'used' => $usersUsed,
                'limit' => $usersLimit,
                'exceeded' => $usersLimit !== null && $usersUsed >= $usersLimit,
            ],
            'professionals' => [
                'used' => $professionalsUsed,
                'limit' => $professionalsLimit,
                'exceeded' => $professionalsLimit !== null && $professionalsUsed >= $professionalsLimit,
            ],
            'consulting_rooms' => [
                'used' => $roomsUsed,
                'limit' => $roomsLimit,
                'exceeded' => $roomsLimit !== null && $roomsUsed >= $roomsLimit,
            ],
        ];
    }

    public function assertCanAddUser(Tenant $tenant): void
    {
        $summary = $this->summaryForTenant($tenant)['users'];

        if ($summary['limit'] !== null && $summary['used'] >= $summary['limit']) {
            throw ValidationException::withMessages([
                'email' => sprintf(
                    'Has alcanzado el límite de %d usuarios activos de tu plan SaaS actual. Contacta a soporte para ampliar tu plan.',
                    $summary['limit'],
                ),
            ]);
        }
    }

    public function assertCanAddProfessional(Tenant $tenant): void
    {
        $summary = $this->summaryForTenant($tenant)['professionals'];

        if ($summary['limit'] !== null && $summary['used'] >= $summary['limit']) {
            throw ValidationException::withMessages([
                'rethus_number' => sprintf(
                    'Has alcanzado el límite de %d médicos activos de tu plan SaaS actual. Contacta a soporte para ampliar tu plan.',
                    $summary['limit'],
                ),
            ]);
        }
    }

    public function assertCanAddConsultingRoom(Tenant $tenant): void
    {
        $summary = $this->summaryForTenant($tenant)['consulting_rooms'];

        if ($summary['limit'] !== null && $summary['used'] >= $summary['limit']) {
            throw ValidationException::withMessages([
                'code' => sprintf(
                    'Has alcanzado el límite de %d consultorios activos de tu plan SaaS actual. Contacta a soporte para ampliar tu plan.',
                    $summary['limit'],
                ),
            ]);
        }
    }

    /**
     * Verifica si el uso actual del tenant cabe dentro de un plan destino (útil antes de programar downgrade).
     *
     * @return array<int, string> Lista de conflictos de cupo (vacía si es compatible)
     */
    public function validateFitForPlan(Tenant $tenant, SaasPlan $targetPlan): array
    {
        $usage = $this->summaryForTenant($tenant);
        $conflicts = [];

        if ($targetPlan->max_users !== null && $usage['users']['used'] > $targetPlan->max_users) {
            $conflicts[] = sprintf(
                'La clínica tiene %d usuarios activos y el plan %s permite máximo %d.',
                $usage['users']['used'],
                $targetPlan->name,
                $targetPlan->max_users,
            );
        }

        if ($targetPlan->max_professionals !== null && $usage['professionals']['used'] > $targetPlan->max_professionals) {
            $conflicts[] = sprintf(
                'La clínica tiene %d médicos activos y el plan %s permite máximo %d.',
                $usage['professionals']['used'],
                $targetPlan->name,
                $targetPlan->max_professionals,
            );
        }

        if ($targetPlan->max_consulting_rooms !== null && $usage['consulting_rooms']['used'] > $targetPlan->max_consulting_rooms) {
            $conflicts[] = sprintf(
                'La clínica tiene %d consultorios activos y el plan %s permite máximo %d.',
                $usage['consulting_rooms']['used'],
                $targetPlan->name,
                $targetPlan->max_consulting_rooms,
            );
        }

        return $conflicts;
    }

    /**
     * @param  array<string, int|null>  $overrides
     */
    private function resolveLimit(string $key, ?SaasPlan $plan, array $overrides): ?int
    {
        if (array_key_exists($key, $overrides)) {
            $override = $overrides[$key];

            return is_int($override) && $override > 0 ? $override : null;
        }

        if (! $plan instanceof SaasPlan) {
            return null;
        }

        return match ($key) {
            'max_users' => $plan->max_users,
            'max_professionals' => $plan->max_professionals,
            'max_consulting_rooms' => $plan->max_consulting_rooms,
            default => null,
        };
    }
}
