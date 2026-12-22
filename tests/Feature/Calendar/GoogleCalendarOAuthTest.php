<?php

declare(strict_types=1);

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Enums\ClinicRole;
use App\Models\CalendarSync;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Integrations\HttpGoogleCalendarClient;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'services.google_calendar.client_id' => 'google-client-test-id',
        'services.google_calendar.client_secret' => 'google-client-test-secret',
    ]);
});

test('doctor can complete Google Calendar OAuth2 flow with encrypted tokens and zero PHI', function (): void {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.real-access-token',
            'refresh_token' => '1//real-refresh-token',
            'expires_in' => 3600,
        ], 200),
        'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response([
            'email' => 'dra.camila@gmail.com',
        ], 200),
    ]);

    app()->instance(GoogleCalendarClientInterface::class, app(HttpGoogleCalendarClient::class));

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-oauth']);
    $doctor = User::factory()->create(['email' => 'camila@clinica.test']);
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'specialty' => 'Medicina Interna',
        ]);
    });

    $redirectResponse = $this->actingAs($doctor)
        ->get('http://ips-oauth.clinica.test/integraciones/google-calendar/conectar');

    $redirectResponse->assertRedirect();
    $targetUrl = $redirectResponse->headers->get('Location');
    expect($targetUrl)->toContain('https://accounts.google.com/o/oauth2/v2/auth')
        ->and($targetUrl)->toContain('access_type=offline');

    parse_str((string) parse_url((string) $targetUrl, PHP_URL_QUERY), $queryParams);
    $state = (string) ($queryParams['state'] ?? '');
    expect($state)->not->toBe('');

    // Intentar callback con state manipulado debe fallar con 403 sin consumir la sesión real?
    // Verificamos primero el callback legítimo con el state emitido.
    $callbackResponse = $this->actingAs($doctor)
        ->get('http://ips-oauth.clinica.test/integraciones/google-calendar/callback?state='.urlencode($state).'&code=oauth-auth-code-123');

    $callbackResponse->assertRedirect('http://ips-oauth.clinica.test/agenda');

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor): void {
        $sync = CalendarSync::query()->first();
        expect($sync)->not->toBeNull()
            ->and($sync->google_account_email)->toBe('dra.camila@gmail.com')
            ->and($sync->sync_enabled)->toBeTrue()
            ->and($sync->hide_patient_pii)->toBeTrue()
            ->and($sync->access_token_encrypted)->toBe('ya29.real-access-token')
            ->and($sync->refresh_token_encrypted)->toBe('1//real-refresh-token');

        $raw = DB::table('calendar_syncs')->where('id', $sync->id)->first();
        expect($raw->access_token_encrypted)->not->toBe('ya29.real-access-token')
            ->and($raw->refresh_token_encrypted)->not->toBe('1//real-refresh-token');

        $this->actingAs($doctor);

        Livewire::test('pages::agenda.index')
            ->assertSee('dra.camila@gmail.com')
            ->call('toggleCalendarSync')
            ->assertHasNoErrors();

        expect($sync->fresh()->sync_enabled)->toBeFalse();

        Livewire::test('pages::agenda.index')
            ->call('disconnectGoogleCalendar')
            ->assertHasNoErrors();

        expect($sync->fresh()->refresh_token_encrypted)->toBeNull()
            ->and($sync->fresh()->sync_enabled)->toBeFalse();
    });
});

test('http google calendar client refreshes expired access token and queries freeBusy slots', function (): void {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.fresh-renewed-token',
            'expires_in' => 3600,
        ], 200),
        'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response([
            'calendars' => [
                'primary' => [
                    'busy' => [
                        ['start' => '2026-12-22T14:00:00Z', 'end' => '2026-12-22T15:00:00Z'],
                    ],
                ],
            ],
        ], 200),
    ]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-refresh']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant): void {
        $professional = Professional::factory()->for($tenant)->create(['user_id' => $doctor->id]);
        $sync = CalendarSync::factory()->for($tenant)->create([
            'professional_id' => $professional->id,
            'access_token_encrypted' => 'expired-token',
            'refresh_token_encrypted' => 'valid-refresh-token',
            'token_expires_at' => now()->subMinutes(10),
        ]);

        $intervals = app(HttpGoogleCalendarClient::class)->fetchBusyIntervals(
            $sync,
            '2026-12-22T00:00:00Z',
            '2026-12-22T23:59:59Z',
        );

        expect($intervals)->toBe([
            ['start' => '2026-12-22T14:00:00Z', 'end' => '2026-12-22T15:00:00Z'],
        ]);

        expect($sync->fresh()->access_token_encrypted)->toBe('ya29.fresh-renewed-token');
    });
});

test('tampered OAuth2 state on Google Calendar callback is rejected with 403', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-oauth-bad']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant): void {
        $doctor->assignRole(ClinicRole::Medico->value);
        Professional::factory()->for($tenant)->create(['user_id' => $doctor->id]);
    });

    $this->actingAs($doctor)
        ->get('http://ips-oauth-bad.clinica.test/integraciones/google-calendar/conectar')
        ->assertRedirect();

    $this->actingAs($doctor)
        ->get('http://ips-oauth-bad.clinica.test/integraciones/google-calendar/callback?state=tampered-state&code=bad-code')
        ->assertForbidden();
});
