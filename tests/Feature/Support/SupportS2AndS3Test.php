<?php

declare(strict_types=1);

use App\Actions\Landlord\AssignOrChangeTenantPlanAction;
use App\Actions\Support\CreateSupportTicketAction;
use App\Actions\Support\GenerateProactiveSupportTicketsAction;
use App\Actions\Support\PromoteTicketReplyToHelpArticleAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\ReportIncidentAffectedAction;
use App\Actions\Support\RequestSensitiveSupportVerificationAction;
use App\Actions\Support\SaveHelpArticleAction;
use App\Actions\Support\SavePlatformIncidentAction;
use App\Actions\Support\SubmitSupportNpsAction;
use App\Actions\Tenancy\ProvisionTenantAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\ClinicRole;
use App\Enums\ErpSyncDirection;
use App\Enums\HelpArticleKind;
use App\Enums\LandlordRole;
use App\Enums\PlatformIncidentKind;
use App\Enums\PlatformIncidentSeverity;
use App\Enums\PlatformIncidentStatus;
use App\Enums\SensitiveSupportActionType;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Models\ErpSyncLog;
use App\Models\SaasPlan;
use App\Models\User;
use App\Notifications\SensitiveSupportVerificationNotification;
use App\Services\Support\ClinicOnboardingChecklistService;
use App\Services\Support\ContextualHelpService;
use App\Services\Support\PlatformIncidentService;
use App\Services\Support\SupportDuplicateDetectionService;
use Database\Seeders\HelpArticlesSeeder;
use Database\Seeders\SaasPlansSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    config()->set('tenancy.base_domain', 'clinica.test');
    config()->set('tenancy.central_domains', ['clinica.test', 'localhost', '127.0.0.1']);
    config()->set('tenancy.landlord_require_mfa', false);
    Notification::fake();
    $this->seed(SaasPlansSeeder::class);
    $this->seed(HelpArticlesSeeder::class);
});

function provisionS2Tenant(string $subdomain, string $name, string $planCode = 'pro'): array
{
    $admin = User::factory()->create();
    $admin->forceFill(['email_verified_at' => now()])->save();

    $tenant = app(ProvisionTenantAction::class)->handle([
        'name' => $name,
        'subdomain' => $subdomain,
        'nit' => '900'.random_int(100000, 999999).'-1',
        'reps_code' => (string) random_int(1000000000, 9999999999),
    ], $admin);

    /** @var SaasPlan $plan */
    $plan = SaasPlan::query()->where('code', $planCode)->firstOrFail();

    app(AssignOrChangeTenantPlanAction::class)->handle(
        $tenant,
        [
            'saas_plan_id' => $plan->id,
            'billing_cycle' => BillingCycle::Monthly,
            'billing_mode' => BillingMode::ManualCourtesy,
        ],
        $admin,
    );

    return [$tenant, $admin];
}

function makeLandlordUser(): User
{
    $user = User::factory()->create();
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->landlord_role = LandlordRole::SuperAdmin;
    $user->save();

    return $user;
}

it('manages global incidents filtered by plan, supports Me afecta reporting, and exposes zero-PHI public status page', function (): void {
    [$tenantPro, $adminPro] = provisionS2Tenant('ips-pro', 'IPS Pro Salud', 'pro');
    [$tenantStarter] = provisionS2Tenant('ips-starter', 'Consultorio Starter', 'starter');
    $landlord = makeLandlordUser();

    $incident = app(SavePlatformIncidentAction::class)->handle([
        'kind' => PlatformIncidentKind::Incident,
        'severity' => PlatformIncidentSeverity::Degraded,
        'status' => PlatformIncidentStatus::Investigating,
        'title' => 'Latencia elevada en pasarela MUV SISPRO',
        'public_message' => 'Estamos monitoreando demoras en el validador MUV.',
        'affected_modules' => ['rips_muv'],
    ], $landlord);

    $service = app(PlatformIncidentService::class);

    // Clínica Pro (con rips_muv) sí ve el incidente; Starter (sin rips_muv) no lo ve
    expect($service->activeForTenant($tenantPro))->toHaveCount(1)
        ->and($service->activeForTenant($tenantStarter))->toHaveCount(0);

    // "Me afecta también" es idempotente
    app(ReportIncidentAffectedAction::class)->handle($incident, $tenantPro, $adminPro);
    app(ReportIncidentAffectedAction::class)->handle($incident, $tenantPro, $adminPro);

    expect($incident->affectedTenants()->count())->toBe(1);

    // Página pública /estado y API /api/status sin PHI ni nombres de clínicas
    get('http://clinica.test/estado')
        ->assertOk()
        ->assertSee('Latencia elevada en pasarela MUV SISPRO')
        ->assertDontSee('IPS Pro Salud');

    getJson('http://clinica.test/api/status')
        ->assertOk()
        ->assertJsonPath('overall', 'degraded')
        ->assertJsonPath('active_incidents.0.title', 'Latencia elevada en pasarela MUV SISPRO');

    // Resolver retira el incidente de las clínicas activas
    app(SavePlatformIncidentAction::class)->handle([
        'kind' => $incident->kind,
        'severity' => $incident->severity,
        'status' => PlatformIncidentStatus::Resolved,
        'title' => $incident->title,
        'public_message' => $incident->public_message,
        'affected_modules' => $incident->affected_modules,
    ], $landlord, $incident);

    expect($service->activeForTenant($tenantPro))->toHaveCount(0);
    getJson('http://clinica.test/api/status')
        ->assertOk()
        ->assertJsonPath('overall', 'operational');
});

it('generates deduplicated proactive tickets on repeated ERP failures and detects cross-tenant duplicate clusters', function (): void {
    [$tenantA, $adminA] = provisionS2Tenant('ips-proactiva-a', 'IPS Proactiva A', 'pro');
    [$tenantB, $adminB] = provisionS2Tenant('ips-proactiva-b', 'IPS Proactiva B', 'pro');

    for ($i = 1; $i <= 3; $i++) {
        ErpSyncLog::withoutGlobalScopes()->create([
            'tenant_id' => $tenantA->id,
            'direction' => ErpSyncDirection::Outbound,
            'entity_type' => 'health_invoice',
            'endpoint' => '/api/v1/documentos-venta/sincronizar',
            'idempotency_key' => 'fail-erp-'.$i,
            'status' => 'failed',
            'http_status' => 502,
            'error_code' => 'BAD_GATEWAY',
        ]);
    }

    $proactiveAction = app(GenerateProactiveSupportTicketsAction::class);
    $firstRun = $proactiveAction->handle(minFailures: 3, source: 'test');
    $secondRun = $proactiveAction->handle(minFailures: 3, source: 'test');

    expect($firstRun['created'])->toBe(1)
        ->and($secondRun['created'])->toBe(0)
        ->and($secondRun['skipped_duplicates'])->toBe(1);

    // 2 clínicas reportan RIPS/MUV en <2h -> detector de incidentes masivos identifica el clúster
    $createTicket = app(CreateSupportTicketAction::class);
    $createTicket->handle($tenantA, $adminA, [
        'category' => SupportTicketCategory::RipsMuv,
        'priority' => SupportTicketPriority::High,
        'subject' => 'Error MUV clínica A',
        'body' => 'Error al radicar paquete RIPS.',
    ]);
    $createTicket->handle($tenantB, $adminB, [
        'category' => SupportTicketCategory::RipsMuv,
        'priority' => SupportTicketPriority::High,
        'subject' => 'Error MUV clínica B',
        'body' => 'Error al radicar paquete RIPS.',
    ]);

    $clusters = app(SupportDuplicateDetectionService::class)->detectClusters(windowHours: 2, minTenants: 2);
    expect($clusters)->toHaveCount(1)
        ->and($clusters[0]['category'])->toBe('rips_muv')
        ->and($clusters[0]['tenant_count'])->toBe(2);
});

it('enforces AdminIps email verification on sensitive requests and records redacted quarterly NPS', function (): void {
    [$tenant, $adminIps] = provisionS2Tenant('ips-sensible', 'IPS Sensible', 'pro');
    $landlord = makeLandlordUser();

    $doctor = User::factory()->create();
    $doctor->forceFill(['email_verified_at' => now()])->save();
    $doctor->tenants()->attach($tenant->id, ['is_active' => true]);
    setPermissionsTeamId($tenant->id);
    $doctor->assignRole(ClinicRole::Medico->value);

    $ticket = app(CreateSupportTicketAction::class)->handle($tenant, $adminIps, [
        'category' => SupportTicketCategory::FacturacionSaas,
        'priority' => SupportTicketPriority::Medium,
        'subject' => 'Solicito cambiar correo de facturación',
        'body' => 'Necesitamos actualizar el correo de facturas.',
    ]);

    $verification = app(RequestSensitiveSupportVerificationAction::class)->handle(
        ticket: $ticket,
        actor: $landlord,
        actionType: SensitiveSupportActionType::ChangeBillingEmail,
        summary: 'Actualizar billing_email a contabilidad@ips.co',
    );

    $verifyPath = null;
    Notification::assertSentTo($adminIps, SensitiveSupportVerificationNotification::class, function (SensitiveSupportVerificationNotification $n) use (&$verifyPath): bool {
        $verifyPath = (string) parse_url($n->verifyUrl, PHP_URL_PATH);

        return str_contains($verifyPath, '/soporte/verificar-solicitud/');
    });

    expect($verifyPath)->not->toBeNull();

    // Un médico NO puede confirmar una solicitud sensible
    actingAs($doctor);
    get("http://ips-sensible.clinica.test{$verifyPath}")->assertForbidden();

    // AdminIps SÍ confirma y queda verificado
    actingAs($adminIps);
    get("http://ips-sensible.clinica.test{$verifyPath}")->assertRedirect();
    expect($verification->fresh()?->isVerified())->toBeTrue();

    // NPS: bloqueado para Médico, permitido para AdminIps con redacción PHI
    expect(fn () => app(SubmitSupportNpsAction::class)->handle($tenant, $doctor, 9, 'Bien'))
        ->toThrow(ValidationException::class);

    $nps = app(SubmitSupportNpsAction::class)->handle(
        tenant: $tenant,
        user: $adminIps,
        score: 10,
        comment: 'Muy bueno, escribir a admin@ejemplo.co cel 3001234567',
    );

    expect($nps->score)->toBe(10)
        ->and($nps->comment)->toContain('[REDACTED_EMAIL]')
        ->and($nps->comment)->toContain('[REDACTED_ID]')
        ->and($nps->comment)->not->toContain('admin@ejemplo.co');
});

it('filters contextual help by role and SaaS plan, guards draft promotion Cero PHI, and evaluates IPS onboarding checklist', function (): void {
    [$tenantPro, $adminPro] = provisionS2Tenant('ips-ayuda-pro', 'IPS Ayuda Pro', 'pro');
    [$tenantStarter, $adminStarter] = provisionS2Tenant('ips-ayuda-starter', 'Consultorio Ayuda Starter', 'starter');
    $landlord = makeLandlordUser();

    $helpService = app(ContextualHelpService::class);

    // Clínica Starter (sin rips_muv) NO ve la guía de RIPS/MUV; Clínica Pro SÍ la ve
    $proSlugs = $helpService->forContext($tenantPro, $adminPro, 'rips.index')->pluck('slug')->all();
    $starterSlugs = $helpService->forContext($tenantStarter, $adminStarter, 'rips.index')->pluck('slug')->all();

    expect($proSlugs)->toContain('rips-corregir-rechazo-muv-nota-rs')
        ->and($starterSlugs)->not->toContain('rips-corregir-rechazo-muv-nota-rs');

    // Promover respuesta de ticket crea borrador sin publicar y redacta PHI accidental
    $ticket = app(CreateSupportTicketAction::class)->handle($tenantPro, $adminPro, [
        'category' => SupportTicketCategory::RipsMuv,
        'priority' => SupportTicketPriority::Medium,
        'subject' => 'Duda código RVC014',
        'body' => '¿Cómo corregir RVC014?',
    ]);

    $reply = app(ReplySupportTicketAction::class)->handle(
        ticket: $ticket,
        author: $landlord,
        body: 'Revisa el campo CUCON; ejemplo correo prueba@clinica.co',
        isFromLandlord: true,
    );

    $draft = app(PromoteTicketReplyToHelpArticleAction::class)->handle($ticket, $reply, $landlord);

    expect($draft->is_published)->toBeFalse()
        ->and($draft->no_phi_verified)->toBeFalse()
        ->and($draft->content_markdown)->toContain('[REDACTED_EMAIL]');

    // No permite publicar sin confirmar no_phi_verified = true
    expect(fn () => app(SaveHelpArticleAction::class)->handle([
        'title' => $draft->title,
        'content_markdown' => $draft->content_markdown,
        'kind' => HelpArticleKind::Guide,
        'no_phi_verified' => false,
        'is_published' => true,
    ], $landlord, $draft))->toThrow(ValidationException::class);

    // Con no_phi_verified = true sí publica
    $published = app(SaveHelpArticleAction::class)->handle([
        'title' => $draft->title,
        'content_markdown' => $draft->content_markdown,
        'kind' => HelpArticleKind::Guide,
        'no_phi_verified' => true,
        'is_published' => true,
    ], $landlord, $draft);
    expect($published->is_published)->toBeTrue();

    // Onboarding IPS evalúa 6 pasos reales (paso 1 NIT/REPS completo al aprovisionar)
    $checklist = app(ClinicOnboardingChecklistService::class)->forTenant($tenantPro);
    expect($checklist['total_count'])->toBe(6)
        ->and($checklist['steps'][0]['completed'])->toBeTrue();

    // Pantallas Landlord de Incidentes y Ayuda accesibles para Landlord y bloqueadas para clínica
    actingAs($landlord);
    get('http://clinica.test/landlord/incidentes')->assertOk()->assertSee('Incidentes y mantenimientos globales');
    get('http://clinica.test/landlord/ayuda')->assertOk()->assertSee('Centro de ayuda y micro-capacitaciones');
});
