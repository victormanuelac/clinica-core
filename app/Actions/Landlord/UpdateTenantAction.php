<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class UpdateTenantAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     nit: string,
     *     reps_code?: string|null,
     *     subdomain?: string|null,
     *     allow_subdomain_change?: bool,
     *     timezone?: string,
     *     city?: string|null,
     *     contact_name?: string|null,
     *     contact_email?: string|null,
     *     billing_email?: string|null,
     *     contact_phone?: string|null,
     *     internal_notes?: string|null,
     * }  $data
     */
    public function handle(Tenant $tenant, array $data, User $actor): Tenant
    {
        $nit = trim($data['nit']);
        $repsCode = isset($data['reps_code']) && trim((string) $data['reps_code']) !== '' ? trim((string) $data['reps_code']) : null;

        if ($repsCode !== null && preg_match('/^\d{12}$/', $repsCode) !== 1) {
            throw ValidationException::withMessages([
                'reps_code' => 'El código de habilitación REPS debe tener exactamente 12 dígitos numéricos.',
            ]);
        }

        $requestedSubdomain = isset($data['subdomain']) && trim((string) $data['subdomain']) !== ''
            ? Str::lower(trim((string) $data['subdomain']))
            : $tenant->subdomain;

        $subdomainChanged = $requestedSubdomain !== $tenant->subdomain;

        if ($subdomainChanged) {
            if (! (bool) ($data['allow_subdomain_change'] ?? false)) {
                throw ValidationException::withMessages([
                    'subdomain' => 'Debe habilitar explícitamente el cambio de subdominio antes de modificarlo.',
                ]);
            }

            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $requestedSubdomain) !== 1) {
                throw ValidationException::withMessages([
                    'subdomain' => 'El subdominio debe tener entre 3 y 50 caracteres (minúsculas, números y guiones internos).',
                ]);
            }

            /** @var array<int, string> $reserved */
            $reserved = array_map(
                static fn (string $item): string => Str::lower(trim($item)),
                (array) config('tenancy.reserved_subdomains', []),
            );

            if (in_array($requestedSubdomain, $reserved, true)) {
                throw ValidationException::withMessages([
                    'subdomain' => sprintf('El subdominio "%s" está reservado por la plataforma.', $requestedSubdomain),
                ]);
            }
        }

        return DB::transaction(function () use ($tenant, $data, $actor, $nit, $repsCode, $requestedSubdomain, $subdomainChanged): Tenant {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if (Tenant::query()->where('nit', $nit)->where('id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'nit' => sprintf('Ya existe otra clínica registrada con el NIT "%s".', $nit),
                ]);
            }

            if ($subdomainChanged && Tenant::query()->where('subdomain', $requestedSubdomain)->where('id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'subdomain' => sprintf('El subdominio "%s" ya pertenece a otra clínica.', $requestedSubdomain),
                ]);
            }

            $previousSubdomain = $locked->subdomain;

            $locked->update([
                'name' => trim($data['name']),
                'nit' => $nit,
                'reps_code' => $repsCode,
                'subdomain' => $requestedSubdomain,
                'timezone' => ($data['timezone'] ?? '') !== '' ? (string) $data['timezone'] : $locked->timezone,
                'city' => $this->nullableTrim($data['city'] ?? null),
                'contact_name' => $this->nullableTrim($data['contact_name'] ?? null),
                'contact_email' => $this->nullableTrim($data['contact_email'] ?? null),
                'billing_email' => $this->nullableTrim($data['billing_email'] ?? null),
                'contact_phone' => $this->nullableTrim($data['contact_phone'] ?? null),
                'internal_notes' => $this->nullableTrim($data['internal_notes'] ?? null),
            ]);

            $this->auditLog->handle(
                action: $subdomainChanged ? LandlordAuditAction::TenantSubdomainChange : LandlordAuditAction::TenantUpdate,
                auditable: $locked,
                actor: $actor,
                targetTenantId: $locked->id,
                metadata: [
                    'from_subdomain' => $previousSubdomain,
                    'to_subdomain' => $locked->subdomain,
                    'nit' => $locked->nit,
                    'reps_code' => $locked->reps_code,
                ],
            );

            return $locked->refresh();
        });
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
