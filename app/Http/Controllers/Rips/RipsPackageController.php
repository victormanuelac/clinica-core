<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rips;

use App\Actions\Rips\BuildRipsRadicationPackageAction;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RipsPackageController extends Controller
{
    public function download(
        Request $request,
        RipsTransmission $transmission,
        TenantContext $tenantContext,
        BuildRipsRadicationPackageAction $builder,
    ): BinaryFileResponse {
        $tenant = $tenantContext->get();
        $user = $request->user();

        if ($tenant === null || ! $user instanceof User || $transmission->tenant_id !== $tenant->id) {
            abort(404);
        }

        Gate::forUser($user)->authorize('view', $transmission);

        $package = $builder->handle($transmission, $user);

        return response()
            ->download($package['path'], $package['filename'], [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            ])
            ->deleteFileAfterSend(true);
    }
}
