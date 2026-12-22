<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

test('RecordAuditLogAction creates an audit entry scoped to the active tenant', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();

    $request = Request::create('/clinical-records/42', 'POST', server: [
        'REMOTE_ADDR' => '190.24.10.5',
        'HTTP_USER_AGENT' => 'PestTestBrowser/1.0',
    ]);
    $request->setUserResolver(fn (): User => $user);

    $context = app(TenantContext::class);
    $context->set($tenant);

    $action = new RecordAuditLogAction($context, $request);

    $log = $action->handle(
        action: AuditAction::Sign,
        auditable: 'clinical_encounter',
        auditableId: 'enc-uuid-42',
        metadata: ['integrity_hash_prefix' => 'a1b2c3d4'],
    );

    expect($log->tenant_id)->toBe($tenant->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->action)->toBe(AuditAction::Sign)
        ->and($log->auditable_type)->toBe('clinical_encounter')
        ->and($log->auditable_id)->toBe('enc-uuid-42')
        ->and($log->ip_address)->toBe('190.24.10.5')
        ->and($log->user_agent)->toBe('PestTestBrowser/1.0')
        ->and($log->metadata)->toBe(['integrity_hash_prefix' => 'a1b2c3d4'])
        ->and($log->created_at)->not->toBeNull();

    $context->clear();
});

test('RecordAuditLogAction fails when no tenant context is available', function (): void {
    $context = app(TenantContext::class);
    $context->clear();

    $action = new RecordAuditLogAction($context);

    expect(fn () => $action->handle(
        action: AuditAction::View,
        auditable: 'clinical_encounter',
        auditableId: '1',
    ))->toThrow(InvalidArgumentException::class);
});

test('AuditLog records are strictly immutable against updates and deletes', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();

    $log = AuditLog::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'action' => AuditAction::Create,
        'auditable_type' => 'patient',
        'auditable_id' => '99',
    ]);

    expect(fn () => $log->update(['auditable_id' => '100']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and($log->fresh()->auditable_id)->toBe('99');
});
