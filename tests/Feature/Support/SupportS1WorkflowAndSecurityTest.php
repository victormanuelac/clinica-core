<?php

declare(strict_types=1);

use App\Actions\Support\CreateSupportTicketAction;
use App\Actions\Support\PurgeExpiredSupportAttachmentsAction;
use App\Actions\Support\ReplySupportTicketAction;
use App\Actions\Support\SubmitSupportCsatAction;
use App\Actions\Support\UpdateSupportTicketStatusAction;
use App\Actions\Tenancy\ProvisionTenantAction;
use App\Enums\ClinicRole;
use App\Enums\LandlordRole;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicketAttachment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SupportTicketUpdatedNotification;
use App\Services\Support\SupportAttachmentService;
use App\Services\Support\SupportTechnicalDiagnosticsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    config()->set('tenancy.base_domain', 'clinica.test');
    config()->set('tenancy.central_domains', ['clinica.test', 'localhost', '127.0.0.1']);
    config()->set('tenancy.landlord_require_mfa', false);
    Storage::fake('local');
    Notification::fake();
});

function provisionSupportTenant(string $subdomain, string $name): Tenant
{
    $bootstrapAdmin = User::factory()->create();
    $bootstrapAdmin->forceFill(['email_verified_at' => now()])->save();

    return app(ProvisionTenantAction::class)->handle([
        'name' => $name,
        'subdomain' => $subdomain,
        'nit' => '900'.random_int(100000, 999999).'-1',
        'reps_code' => (string) random_int(1000000000, 9999999999),
    ], $bootstrapAdmin);
}

function createTenantStaff(Tenant $tenant, ClinicRole $role): User
{
    $user = User::factory()->create();
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->tenants()->attach($tenant->id, ['is_active' => true]);
    setPermissionsTeamId($tenant->id);
    $user->assignRole($role->value);

    return $user;
}

function createLandlordOperator(): User
{
    $user = User::factory()->create();
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->landlord_role = LandlordRole::SuperAdmin;
    $user->save();

    return $user;
}

it('assigns an opaque X-Request-Id header on web responses', function (): void {
    $response = get('http://clinica.test/');

    $response->assertOk();
    expect((string) $response->headers->get('X-Request-Id'))->toStartWith('req_');
});

it('creates sequential tickets with SLA, enforces no-PHI attachment guard, sends zero-body email, and purges expired files', function (): void {
    $tenant = provisionSupportTenant('soporte-norte', 'Clínica Norte IPS');
    $doctor = createTenantStaff($tenant, ClinicRole::Medico);

    $action = app(CreateSupportTicketAction::class);
    $pdf = UploadedFile::fake()->create('evidencia.pdf', 120, 'application/pdf');

    // Rechaza adjunto sin confirmación explícita de Cero PHI
    expect(fn () => $action->handle(
        tenant: $tenant,
        requester: $doctor,
        data: [
            'category' => SupportTicketCategory::RipsMuv,
            'priority' => SupportTicketPriority::High,
            'subject' => 'Error RVC014 en radicación',
            'body' => 'Al intentar radicar la nota RS aparece rechazo RVC014.',
        ],
        attachment: $pdf,
        noPhiConfirmed: false,
    ))->toThrow(ValidationException::class);

    // Con confirmación Cero PHI funciona y guarda en disco privado local
    $ticket1 = $action->handle(
        tenant: $tenant,
        requester: $doctor,
        data: [
            'category' => SupportTicketCategory::RipsMuv,
            'priority' => SupportTicketPriority::High,
            'subject' => 'Error RVC014 en radicación',
            'body' => 'SECRETO_CUERPO_NO_DEBE_SALIR_EN_CORREO',
            'context_request_id' => 'req_test_123456',
            'context_route' => 'rips.index',
        ],
        attachment: $pdf,
        noPhiConfirmed: true,
    );

    $ticket2 = $action->handle(
        tenant: $tenant,
        requester: $doctor,
        data: [
            'category' => SupportTicketCategory::Agenda,
            'priority' => SupportTicketPriority::Low,
            'subject' => 'Consulta horario consultorio',
            'body' => 'Consulta sobre configuración de jornada sabatina.',
        ],
    );

    expect($ticket1->ticket_number)->toMatch('/^SUP-\d{4}-00001$/')
        ->and($ticket2->ticket_number)->toMatch('/^SUP-\d{4}-00002$/')
        ->and($ticket1->first_response_due_at->isFuture())->toBeTrue();

    /** @var SupportTicketAttachment $attachment */
    $attachment = $ticket1->attachments()->firstOrFail();
    expect($attachment->disk)->toBe('local')
        ->and($attachment->no_phi_confirmed)->toBeTrue();
    Storage::disk('local')->assertExists($attachment->storage_path);

    // Correo sin cuerpo del mensaje y con aviso anti-phishing
    Notification::assertSentTo($doctor, SupportTicketUpdatedNotification::class, function (SupportTicketUpdatedNotification $notification) use ($doctor, $ticket1): bool {
        $mail = $notification->toMail($doctor);
        $rendered = implode("\n", array_merge($mail->introLines, $mail->outroLines));

        return str_contains($rendered, $ticket1->ticket_number)
            && str_contains($rendered, 'Aviso contra suplantación')
            && ! str_contains($rendered, 'SECRETO_CUERPO_NO_DEBE_SALIR_EN_CORREO');
    });

    // Descarga firmada funciona para el solicitante y falla sin firma
    actingAs($doctor);
    get("http://soporte-norte.clinica.test/soporte/adjuntos/{$attachment->id}")->assertForbidden();

    $signedUrl = app(SupportAttachmentService::class)->signedTenantDownloadUrl($attachment);
    $signedPath = (string) parse_url($signedUrl, PHP_URL_PATH).'?'.(string) parse_url($signedUrl, PHP_URL_QUERY);
    $downloadResponse = get("http://soporte-norte.clinica.test{$signedPath}")
        ->assertOk();
    expect((string) $downloadResponse->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('no-cache');

    // Purga automática de adjuntos vencidos elimina el archivo físico y marca purged_at
    $attachment->forceFill(['purge_after_at' => now()->utc()->subMinute()])->save();
    $purged = app(PurgeExpiredSupportAttachmentsAction::class)->handle('test');

    expect($purged)->toBe(1)
        ->and($attachment->fresh()?->isPurged())->toBeTrue();
    Storage::disk('local')->assertMissing($attachment->storage_path);
});

it('enforces strict tenant isolation, requester vs AdminIps visibility, and hides internal Landlord notes', function (): void {
    $tenantA = provisionSupportTenant('clinica-a', 'Clínica A');
    $tenantB = provisionSupportTenant('clinica-b', 'Clínica B');

    $doctorA1 = createTenantStaff($tenantA, ClinicRole::Medico);
    $doctorA2 = createTenantStaff($tenantA, ClinicRole::Medico);
    $adminA = createTenantStaff($tenantA, ClinicRole::AdminIps);
    $adminB = createTenantStaff($tenantB, ClinicRole::AdminIps);
    $landlord = createLandlordOperator();

    $ticket = app(CreateSupportTicketAction::class)->handle(
        tenant: $tenantA,
        requester: $doctorA1,
        data: [
            'category' => SupportTicketCategory::FluviaErp,
            'priority' => SupportTicketPriority::Medium,
            'subject' => 'Error de sincronización Fluvia',
            'body' => 'Detalle operativo del error de sincronización.',
        ],
    );

    // El usuario de clínica NO puede crear notas internas
    expect(fn () => app(ReplySupportTicketAction::class)->handle(
        ticket: $ticket,
        author: $doctorA1,
        body: 'Intento de nota interna',
        isFromLandlord: false,
        isInternalNote: true,
    ))->toThrow(ValidationException::class);

    // Landlord agrega nota interna y respuesta pública
    app(ReplySupportTicketAction::class)->handle(
        ticket: $ticket,
        author: $landlord,
        body: 'NOTA_INTERNA_CONFIDENCIAL_LANDLORD',
        isFromLandlord: true,
        isInternalNote: true,
    );

    app(ReplySupportTicketAction::class)->handle(
        ticket: $ticket,
        author: $landlord,
        body: 'RESPUESTA_PUBLICA_PARA_CLINICA',
        isFromLandlord: true,
        isInternalNote: false,
    );

    // En la vista del solicitante (Clínica A) ve la respuesta pública y NUNCA la nota interna
    actingAs($doctorA1);
    $this->withServerVariables(['HTTP_HOST' => 'clinica-a.clinica.test']);
    get('http://clinica-a.clinica.test/soporte?ticket='.$ticket->ticket_number)
        ->assertOk()
        ->assertSee('RESPUESTA_PUBLICA_PARA_CLINICA')
        ->assertDontSee('NOTA_INTERNA_CONFIDENCIAL_LANDLORD');

    // Otro médico de la misma clínica NO ve tickets ajenos
    actingAs($doctorA2);
    get('http://clinica-a.clinica.test/soporte?ticket='.$ticket->ticket_number)
        ->assertOk()
        ->assertDontSee('RESPUESTA_PUBLICA_PARA_CLINICA');

    // AdminIps de Clínica A SÍ ve todos los tickets de su clínica
    actingAs($adminA);
    get('http://clinica-a.clinica.test/soporte?ticket='.$ticket->ticket_number)
        ->assertOk()
        ->assertSee('RESPUESTA_PUBLICA_PARA_CLINICA')
        ->assertDontSee('NOTA_INTERNA_CONFIDENCIAL_LANDLORD');

    // AdminIps de Clínica B jamás ve tickets de Clínica A
    actingAs($adminB);
    get('http://clinica-b.clinica.test/soporte?ticket='.$ticket->ticket_number)
        ->assertOk()
        ->assertDontSee($ticket->ticket_number)
        ->assertDontSee('RESPUESTA_PUBLICA_PARA_CLINICA');
});

it('renders Landlord support inbox with zero-PHI diagnostics, status update, and redacted CSAT rating', function (): void {
    $tenant = provisionSupportTenant('clinica-diag', 'Clínica Diagnóstico IPS');
    $adminIps = createTenantStaff($tenant, ClinicRole::AdminIps);
    $landlord = createLandlordOperator();

    $ticket = app(CreateSupportTicketAction::class)->handle(
        tenant: $tenant,
        requester: $adminIps,
        data: [
            'category' => SupportTicketCategory::RipsMuv,
            'priority' => SupportTicketPriority::Critical,
            'subject' => 'Cola MUV detenida',
            'body' => 'Las transmisiones quedaron pendientes.',
            'context_request_id' => 'req_diag_999',
            'context_route' => 'rips.index',
        ],
    );

    $diagnostics = app(SupportTechnicalDiagnosticsService::class)->forTicket($ticket);
    expect($diagnostics['request_id'])->toBe('req_diag_999')
        ->and($diagnostics)->not->toHaveKey('patients')
        ->and($diagnostics)->not->toHaveKey('clinical_encounters');

    // Landlord abre /landlord/soporte y marca el ticket como resuelto
    actingAs($landlord);
    get('http://clinica.test/landlord/soporte')
        ->assertOk()
        ->assertSee($ticket->ticket_number)
        ->assertSee('Bandeja de soporte Landlord');

    app(UpdateSupportTicketStatusAction::class)->handle(
        ticket: $ticket,
        actor: $landlord,
        status: SupportTicketStatus::Resolved,
        priority: SupportTicketPriority::Critical,
        assignedLandlordUserId: $landlord->id,
        updateAssignee: true,
    );

    // CSAT redacta accidental email/cédula antes de guardar
    $rated = app(SubmitSupportCsatAction::class)->handle(
        ticket: $ticket->fresh(),
        score: 5,
        comment: 'Excelente atención, contacto paciente@correo.com CC 1098765432',
    );

    expect($rated->csat_score)->toBe(5)
        ->and($rated->csat_comment)->toContain('[REDACTED_EMAIL]')
        ->and($rated->csat_comment)->toContain('[REDACTED_ID]')
        ->and($rated->csat_comment)->not->toContain('paciente@correo.com')
        ->and($rated->csat_comment)->not->toContain('1098765432');

    // Livewire Landlord component funciona con macros y selección de ticket
    Livewire::actingAs($landlord)
        ->test('pages::landlord.support.index')
        ->call('selectTicket', $ticket->id)
        ->call('applyMacro', 'rips_muv')
        ->assertSet('isInternalNote', false)
        ->call('sendReply')
        ->assertHasNoErrors();
});
