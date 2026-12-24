<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\ClinicRole;
use App\Models\SupportSensitiveVerification;
use App\Models\Tenant;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

readonly class VerifySensitiveSupportAction
{
    public function handle(string $plainToken, Tenant $tenant, User $actor): SupportSensitiveVerification
    {
        if (! $actor->hasRole(ClinicRole::AdminIps->value)) {
            throw new HttpException(403, 'Solo el Administrador IPS registrado puede confirmar solicitudes sensibles.');
        }

        $verification = SupportSensitiveVerification::query()
            ->where('tenant_id', $tenant->id)
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();

        if (! $verification instanceof SupportSensitiveVerification) {
            throw new HttpException(404, 'Solicitud de verificación no encontrada o inválida.');
        }

        if ($verification->isExpired()) {
            throw new HttpException(410, 'El enlace de verificación expiró. Solicita uno nuevo en el ticket.');
        }

        if (! $verification->isVerified()) {
            $verification->forceFill([
                'verified_by_user_id' => $actor->id,
                'verified_at' => now()->utc(),
            ])->save();
        }

        return $verification->refresh();
    }
}
