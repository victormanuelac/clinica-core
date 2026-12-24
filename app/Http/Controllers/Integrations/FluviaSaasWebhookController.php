<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Actions\Landlord\ProcessFluviaSaasWebhookAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FluviaSaasWebhookController
{
    public function __invoke(Request $request, ProcessFluviaSaasWebhookAction $action): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();
        $timestamp = (string) $request->header('X-Fluvia-Timestamp', '');
        $signature = (string) (
            $request->header('X-Fluvia-Signature')
            ?: $request->header('X-Fluvia-Webhook-Signature', '')
        );

        $result = $action->handle(
            rawBody: $rawBody,
            payload: $payload,
            timestampHeader: $timestamp,
            signatureHeader: $signature,
        );

        return response()->json($result, 200);
    }
}
