<?php

declare(strict_types=1);

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Services\Support\PlatformIncidentService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class PlatformStatusController extends Controller
{
    public function show(PlatformIncidentService $incidentService): View
    {
        return view('status.index', [
            'status' => $incidentService->publicStatusSummary(),
        ]);
    }

    public function json(PlatformIncidentService $incidentService): JsonResponse
    {
        return response()
            ->json($incidentService->publicStatusSummary())
            ->header('Cache-Control', 'public, max-age=30');
    }
}
