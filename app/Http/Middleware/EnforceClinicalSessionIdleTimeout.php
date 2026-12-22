<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceClinicalSessionIdleTimeout
{
    private const SESSION_KEY = 'clinica.last_activity_ts';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || $request->user() === null || $request->routeIs('logout')) {
            return $next($request);
        }

        $timeoutMinutes = max(1, (int) config('clinica.session.idle_timeout_minutes', 30));
        $timeoutSeconds = $timeoutMinutes * 60;
        $now = now()->getTimestamp();
        $lastActivity = $request->session()->get(self::SESSION_KEY);

        if (is_int($lastActivity) && ($now - $lastActivity) > $timeoutSeconds) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json([
                    'message' => 'Sesión cerrada por inactividad clínica (Ley 1581).',
                ], 401);
            }

            return redirect()->route('login')->with(
                'status',
                'Sesión cerrada por inactividad clínica (Ley 1581).',
            );
        }

        $request->session()->put(self::SESSION_KEY, $now);

        return $next($request);
    }
}
