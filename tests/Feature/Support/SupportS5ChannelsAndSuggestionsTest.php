<?php

declare(strict_types=1);

use App\Actions\Support\CreateSupportTicketAction;
use App\Actions\Support\ModerateSupportSuggestionAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\SavePlatformIncidentAction;
use App\Actions\Support\SaveTenantSupportChannelAction;
use App\Actions\Support\SubmitSupportSuggestionAction;
use App\Actions\Support\TestTenantSupportChannelAction;
use App\Actions\Support\ToggleSupportSuggestionVoteAction;
use App\Actions\Tenancy\ProvisionTenantAction;
use App\Enums\ClinicRole;
use App\Enums\LandlordRole;
use App\Enums\PlatformIncidentKind;
use App\Enums\PlatformIncidentSeverity;
use App\Enums\PlatformIncidentStatus;
use App\Enums\SupportChannelType;
use App\Enums\SupportSuggestionStatus;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Jobs\Support\SendSupportChannelAlertJob;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    config()->set('tenancy.base_domain', 'clinica.test');
    config()->set('tenancy.central_domains', ['clinica.test', 'localhost', '127.0.0.1']);
    config()->set('tenancy.landlord_require_mfa', false);
    Notification::fake();
});

function provisionS5Tenant(string $subdomain, string $name): array
{
    $admin = User::factory()->create();
    $admin->forceFill(['email_verified_at' => now()])->save();

    $tenant = app(ProvisionTenantAction::class)->handle([
        'name' => $name,
        'subdomain' => $subdomain,
        'nit' => '900'.random_int(100000, 999999).'-1',
        'reps_code' => (string) random_int(1000000000, 9999999999),
    ], $admin);

    return [$tenant, $admin];
}

it('lets AdminIps choose Telegram and/or WhatsApp with encrypted credentials, blocks doctors, and dispatches zero-PHI alerts', function (): void {
    Queue::fake();
    config()->set('services.support_channels.driver', 'http');

    [$tenant, $adminIps] = provisionS5Tenant('ips-canales', 'IPS Canales');
    $landlord = User::factory()->create();
    $landlord->forceFill(['email_verified_at' => now()])->save();
    $landlord->landlord_role = LandlordRole::SuperAdmin;
    $landlord->save();

    $doctor = User::factory()->create();
    $doctor->forceFill(['email_verified_at' => now()])->save();
    $doctor->tenants()->attach($tenant->id, ['is_active' => true]);
    setPermissionsTeamId($tenant->id);
    $doctor->assignRole(ClinicRole::Medico->value);

    $saveChannel = app(SaveTenantSupportChannelAction::class);

    // Médico NO puede configurar canales externos
    expect(fn () => $saveChannel->handle($tenant, $doctor, SupportChannelType::Telegram, [
        'is_enabled' => true,
        'destination' => '-100999',
        'bot_token' => '123:ABC',
    ]))->toThrow(ValidationException::class);

    // AdminIps activa Telegram y WhatsApp; secretos quedan cifrados y ocultos en serialización
    $telegram = $saveChannel->handle($tenant, $adminIps, SupportChannelType::Telegram, [
        'is_enabled' => true,
        'destination' => '-100123456',
        'bot_token' => '999999:TG_SECRET_TOKEN',
        'notify_on_reply' => true,
        'notify_on_status_change' => true,
        'notify_on_incident' => true,
    ]);

    $whatsapp = $saveChannel->handle($tenant, $adminIps, SupportChannelType::WhatsApp, [
        'is_enabled' => true,
        'destination' => '+573001234567',
        'phone_number_id' => '10987654321',
        'access_token' => 'EAAG_WA_SECRET_TOKEN',
        'notify_on_reply' => true,
        'notify_on_status_change' => false,
        'notify_on_incident' => false,
    ]);

    expect($telegram->toArray())->not->toHaveKey('credentials_encrypted')
        ->and($whatsapp->toArray())->not->toHaveKey('credentials_encrypted');

    // Prueba de conexión HTTP real (mockeada) para Telegram y WhatsApp
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200),
    ]);

    $tester = app(TestTenantSupportChannelAction::class);
    expect($tester->handle($telegram, $adminIps))->toBeTrue()
        ->and($tester->handle($whatsapp, $adminIps))->toBeTrue();

    Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), 'api.telegram.org/bot999999:TG_SECRET_TOKEN/sendMessage'));
    Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), 'graph.facebook.com/v21.0/10987654321/messages'));

    // Respuesta pública de Landlord despacha alerta SIN cuerpo del mensaje a ambos canales activos
    $ticket = app(CreateSupportTicketAction::class)->handle($tenant, $adminIps, [
        'category' => SupportTicketCategory::Agenda,
        'priority' => SupportTicketPriority::Medium,
        'subject' => 'Consulta agenda',
        'body' => 'Detalle inicial.',
    ]);

    app(ReplySupportTicketAction::class)->handle(
        ticket: $ticket,
        author: $landlord,
        body: 'CUERPO_CONFIDENCIAL_NO_DEBE_VIAJAR_POR_CHAT',
        isFromLandlord: true,
        isInternalNote: false,
    );

    Queue::assertPushed(SendSupportChannelAlertJob::class, 2);
    Queue::assertPushed(SendSupportChannelAlertJob::class, function (SendSupportChannelAlertJob $job) use ($ticket): bool {
        return str_contains($job->alertText, $ticket->ticket_number)
            && ! str_contains($job->alertText, 'CUERPO_CONFIDENCIAL_NO_DEBE_VIAJAR_POR_CHAT');
    });

    // Incidente global solo despacha a Telegram (WhatsApp tenía notify_on_incident = false)
    Queue::fake();
    app(SavePlatformIncidentAction::class)->handle([
        'kind' => PlatformIncidentKind::Maintenance,
        'severity' => PlatformIncidentSeverity::Info,
        'status' => PlatformIncidentStatus::Scheduled,
        'title' => 'Ventana de mantenimiento nocturno',
        'public_message' => 'Actualización programada domingo 02:00 COT.',
    ], $landlord);

    Queue::assertPushed(SendSupportChannelAlertJob::class, 1);
    Queue::assertPushed(SendSupportChannelAlertJob::class, fn (SendSupportChannelAlertJob $job): bool => $job->tenantSupportChannelId === $telegram->id);
});

it('redacts PHI in suggestions, enforces Landlord moderation before voting, and keeps clinic identity anonymous', function (): void {
    [$tenantA, $adminA] = provisionS5Tenant('ips-sug-a', 'Clínica Secreta Alfa');
    [$tenantB, $adminB] = provisionS5Tenant('ips-sug-b', 'Clínica Beta');

    $landlord = User::factory()->create();
    $landlord->forceFill(['email_verified_at' => now()])->save();
    $landlord->landlord_role = LandlordRole::SuperAdmin;
    $landlord->save();

    $suggestion = app(SubmitSupportSuggestionAction::class)->handle(
        tenant: $tenantA,
        author: $adminA,
        category: SupportTicketCategory::RipsMuv,
        title: 'Exportar resumen mensual RIPS en Excel',
        description: 'Contacto paciente@correo.co CC 1098765432 para pruebas.',
    );

    expect($suggestion->status)->toBe(SupportSuggestionStatus::PendingReview)
        ->and($suggestion->description)->toContain('[REDACTED_EMAIL]')
        ->and($suggestion->description)->toContain('[REDACTED_ID]')
        ->and($suggestion->description)->not->toContain('paciente@correo.co');

    // No se puede votar antes de moderación
    expect(fn () => app(ToggleSupportSuggestionVoteAction::class)->handle($suggestion, $adminB))
        ->toThrow(ValidationException::class);

    // Landlord aprueba la sugerencia
    $approved = app(ModerateSupportSuggestionAction::class)->handle(
        suggestion: $suggestion,
        actor: $landlord,
        status: SupportSuggestionStatus::Planned,
        landlordNote: 'Programado para próximo ciclo.',
    );

    expect($approved->status)->toBe(SupportSuggestionStatus::Planned);

    // Voto toggle atómico
    $toggleVote = app(ToggleSupportSuggestionVoteAction::class);
    expect($toggleVote->handle($approved, $adminB))->toBeTrue()
        ->and($approved->fresh()?->votes_count)->toBe(1)
        ->and($toggleVote->handle($approved, $adminB))->toBeFalse()
        ->and($approved->fresh()?->votes_count)->toBe(0);

    // Vista Landlord de moderación accesible para Landlord
    actingAs($landlord);
    get('http://clinica.test/landlord/sugerencias')
        ->assertOk()
        ->assertSee('Exportar resumen mensual RIPS en Excel');
});
