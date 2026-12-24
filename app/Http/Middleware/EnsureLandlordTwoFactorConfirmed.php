<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLandlordTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('tenancy.landlord_require_mfa', false)) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user instanceof User || ! $user->hasConfirmedMfa()) {
            return redirect()
                ->route('security.edit')
                ->with('status', 'Debe activar 2FA (TOTP) o un Passkey WebAuthn antes de acceder al panel Landlord.');
        }

        return $next($request);
    }
}
