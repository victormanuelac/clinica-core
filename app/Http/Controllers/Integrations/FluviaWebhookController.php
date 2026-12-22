<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Actions\Integrations\ProcessFluviaWebhookAction;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class FluviaWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $tenantSubdomain,
        ProcessFluviaWebhookAction $action,
    ): JsonResponse {
        $tenant = Tenant::query()
            ->active()
            ->where('subdomain', $tenantSubdomain)
            ->firstOrFail();

        $rawBody = $request->getContent();
        /** @var mixed $decoded */
        $decoded = json_decode($rawBody, true);
        /** @var array<string, mixed> $payload */
        $payload = is_array($decoded) ? $decoded : [];

        $result = $action->handle(
            tenant: $tenant,
            rawBody: $rawBody,
            payload: $payload,
            timestampHeader: (string) $request->header('X-Fluvia-Timestamp', ''),
            signatureHeader: (string) $request->header('X-Fluvia-Signature', ''),
        );

        return response()->json($result, 200);
    }
}
