<?php

declare(strict_types=1);

use App\Http\Controllers\Integrations\FluviaSaasWebhookController;
use App\Http\Controllers\Integrations\FluviaWebhookController;
use App\Http\Controllers\Support\PlatformStatusController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/fluvia/{tenantSubdomain}', FluviaWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.webhooks.fluvia');

Route::post('webhooks/fluvia-saas', FluviaSaasWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.webhooks.fluvia-saas');

Route::get('status', [PlatformStatusController::class, 'json'])
    ->middleware('throttle:60,1')
    ->name('api.status');
