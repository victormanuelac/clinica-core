<?php

declare(strict_types=1);

namespace App\Http\Controllers\Support;

use App\Actions\Support\VerifySensitiveSupportAction;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SensitiveSupportVerificationController extends Controller
{
    public function __invoke(
        Request $request,
        string $token,
        VerifySensitiveSupportAction $action,
        TenantContext $tenantContext,
    ): RedirectResponse {
        /** @var Tenant $tenant */
        $tenant = $tenantContext->get();
        /** @var User $user */
        $user = $request->user();

        $verification = $action->handle($token, $tenant, $user);

        return redirect()
            ->route('support.index')
            ->with('status', sprintf(
                'Solicitud sensible confirmada (%s). Soporte Landlord ya puede proceder de forma segura.',
                $verification->action_type->label(),
            ));
    }
}
