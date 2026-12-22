<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Actions\Calendar\ConnectGoogleCalendarAction;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Models\CalendarSync;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class GoogleCalendarOAuthController extends Controller
{
    private const SESSION_STATE_KEY = 'google_calendar_oauth_state';

    public function redirect(
        Request $request,
        TenantContext $tenantContext,
        GoogleCalendarClientInterface $client,
    ): RedirectResponse {
        $user = $request->user();
        $tenantId = $tenantContext->id();

        if (! $user instanceof User || $tenantId === null) {
            abort(403);
        }

        $professional = Professional::query()
            ->active()
            ->where('user_id', $user->id)
            ->first();

        if (! $professional instanceof Professional) {
            return redirect()
                ->route('agenda.index')
                ->with('status', 'Su usuario aún no tiene perfil profesional activo para vincular Google Calendar.');
        }

        Gate::forUser($user)->authorize('connect', [CalendarSync::class, $professional]);

        $nonce = Str::random(40);
        $request->session()->put(self::SESSION_STATE_KEY, [
            'nonce' => $nonce,
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'professional_id' => $professional->id,
        ]);

        $redirectUri = $this->resolveRedirectUri();

        return redirect()->away($client->buildAuthorizationUrl($nonce, $redirectUri));
    }

    public function callback(
        Request $request,
        TenantContext $tenantContext,
        GoogleCalendarClientInterface $client,
        ConnectGoogleCalendarAction $action,
    ): RedirectResponse {
        $user = $request->user();
        $tenantId = $tenantContext->id();

        if (! $user instanceof User || $tenantId === null) {
            abort(403);
        }

        /** @var mixed $sessionState */
        $sessionState = $request->session()->pull(self::SESSION_STATE_KEY);
        $state = $request->query('state');
        $code = $request->query('code');

        if (
            ! is_array($sessionState)
            || ! is_string($state)
            || ! is_string($code)
            || $code === ''
            || ! hash_equals((string) ($sessionState['nonce'] ?? ''), $state)
            || (int) ($sessionState['tenant_id'] ?? 0) !== $tenantId
            || (int) ($sessionState['user_id'] ?? 0) !== $user->id
        ) {
            abort(403, 'Estado de autorización OAuth2 inválido o expirado.');
        }

        $professional = Professional::query()
            ->active()
            ->findOrFail((int) ($sessionState['professional_id'] ?? 0));

        Gate::forUser($user)->authorize('connect', [CalendarSync::class, $professional]);

        $tokenData = $client->exchangeAuthorizationCode($code, $this->resolveRedirectUri());
        $action->handle($professional, $tokenData, $user);

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Google Calendar conectado en modo privado (cero datos clínicos).');
    }

    private function resolveRedirectUri(): string
    {
        $configured = config('services.google_calendar.redirect');

        return is_string($configured) && $configured !== ''
            ? $configured
            : route('integrations.google-calendar.callback');
    }
}
