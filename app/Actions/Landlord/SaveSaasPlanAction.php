<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\SaasPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SaveSaasPlanAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     price_monthly_cop: string|int|float,
     *     price_quarterly_cop?: string|int|float|null,
     *     price_yearly_cop?: string|int|float|null,
     *     currency?: string,
     *     fluvia_item_code_monthly?: string|null,
     *     fluvia_item_code_yearly?: string|null,
     *     trial_days?: int,
     *     grace_days?: int,
     *     max_users?: int|string|null,
     *     max_professionals?: int|string|null,
     *     max_consulting_rooms?: int|string|null,
     *     max_monthly_encounters?: int|string|null,
     *     feature_flags?: array<string, bool>,
     *     is_active?: bool,
     *     is_featured?: bool,
     *     sort_order?: int,
     * }  $data
     */
    public function handle(array $data, User $actor, ?SaasPlan $existing = null): SaasPlan
    {
        $code = Str::slug(trim($data['code']));

        if ($code === '') {
            throw ValidationException::withMessages([
                'code' => 'El código del plan es obligatorio y debe ser alfanumérico.',
            ]);
        }

        $monthlyPrice = (float) $data['price_monthly_cop'];

        if ($monthlyPrice < 0.0) {
            throw ValidationException::withMessages([
                'price_monthly_cop' => 'El precio mensual no puede ser negativo.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $existing, $code, $monthlyPrice): SaasPlan {
            $duplicate = SaasPlan::query()
                ->where('code', $code)
                ->when($existing instanceof SaasPlan, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => sprintf('Ya existe un plan SaaS con el código "%s".', $code),
                ]);
            }

            $normalizedFeatures = [];

            foreach (array_keys(SaasPlan::availableFeatures()) as $featureKey) {
                $normalizedFeatures[$featureKey] = (bool) (($data['feature_flags'] ?? [])[$featureKey] ?? false);
            }

            $payload = [
                'code' => $code,
                'name' => trim($data['name']),
                'description' => ($data['description'] ?? '') !== '' ? trim((string) $data['description']) : null,
                'price_monthly_cop' => number_format($monthlyPrice, 2, '.', ''),
                'price_quarterly_cop' => $this->nullableMoney($data['price_quarterly_cop'] ?? null),
                'price_yearly_cop' => $this->nullableMoney($data['price_yearly_cop'] ?? null),
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'COP'))) ?: 'COP',
                'fluvia_item_code_monthly' => $this->nullableTrim($data['fluvia_item_code_monthly'] ?? null),
                'fluvia_item_code_yearly' => $this->nullableTrim($data['fluvia_item_code_yearly'] ?? null),
                'trial_days' => max(0, (int) ($data['trial_days'] ?? 14)),
                'grace_days' => max(0, (int) ($data['grace_days'] ?? 7)),
                'max_users' => $this->nullablePositiveInt($data['max_users'] ?? null),
                'max_professionals' => $this->nullablePositiveInt($data['max_professionals'] ?? null),
                'max_consulting_rooms' => $this->nullablePositiveInt($data['max_consulting_rooms'] ?? null),
                'max_monthly_encounters' => $this->nullablePositiveInt($data['max_monthly_encounters'] ?? null),
                'feature_flags' => $normalizedFeatures,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
            ];

            if ($existing instanceof SaasPlan) {
                $existing->update($payload);
                $plan = $existing->refresh();
                $action = LandlordAuditAction::PlanUpdate;
            } else {
                $plan = SaasPlan::query()->create($payload);
                $action = LandlordAuditAction::PlanCreate;
            }

            $this->auditLog->handle(
                action: $action,
                auditable: $plan,
                actor: $actor,
                metadata: [
                    'code' => $plan->code,
                    'price_monthly_cop' => $plan->price_monthly_cop,
                    'is_active' => $plan->is_active,
                ],
            );

            return $plan;
        });
    }

    private function nullableMoney(string|int|float|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format(max(0.0, (float) $value), 2, '.', '');
    }

    private function nullablePositiveInt(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $parsed = (int) $value;

        return $parsed > 0 ? $parsed : null;
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
