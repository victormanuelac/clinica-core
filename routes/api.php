<?php

declare(strict_types=1);

use App\Http\Controllers\Integrations\FluviaWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/fluvia/{tenantSubdomain}', FluviaWebhookController::class)
    ->name('api.webhooks.fluvia');
