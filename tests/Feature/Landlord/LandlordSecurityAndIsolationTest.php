<?php

declare(strict_types=1);

use App\Enums\LandlordAuditAction;
use App\Enums\LandlordRole;
use App\Models\LandlordAuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
    ]);
});

test('landlord routes return 404 on clinic subdomains, 403 for non-landlord users, and 200 with no-store on central domain', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-norte']);

    $regularUser = User::factory()->create();
    $landlordAdmin = User::factory()->create();
    $landlordAdmin->landlord_role = LandlordRole::SuperAdmin;
    $landlordAdmin->save();
    $tenant->users()->attach($landlordAdmin->id, ['is_active' => true]);

    // Desde subdominio de clínica -> 404 estricto (aislamiento de host)
    $this->actingAs($landlordAdmin)
        ->get('http://ips-norte.clinica.test/landlord')
        ->assertNotFound();

    // Usuario normal en dominio central -> 403
    $this->actingAs($regularUser)
        ->get('http://clinica.test/landlord')
        ->assertForbidden();

    // Operador Landlord en dominio central -> 200 + Cache-Control no-store
    $response = $this->actingAs($landlordAdmin)
        ->get('http://clinica.test/landlord')
        ->assertOk()
        ->assertSee('Consola Landlord SaaS');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

test('landlord MFA guard redirects operators without 2FA or passkey when enabled', function (): void {
    config(['tenancy.landlord_require_mfa' => true]);

    $operator = User::factory()->create(['two_factor_confirmed_at' => null]);
    $operator->landlord_role = LandlordRole::SuperAdmin;
    $operator->save();

    $this->actingAs($operator)
        ->get('http://clinica.test/landlord')
        ->assertRedirect(route('security.edit'));

    $operator->forceFill(['two_factor_confirmed_at' => now()])->save();

    $this->actingAs($operator)
        ->get('http://clinica.test/landlord')
        ->assertOk();
});

test('suspended tenant subdomain responds 423 Locked with Stark Sand notice while archived returns 404', function (): void {
    Tenant::factory()->suspended('Mora 15 días')->create([
        'subdomain' => 'ips-bloqueada',
    ]);

    Tenant::factory()->inactive()->create([
        'subdomain' => 'ips-archivada',
    ]);

    $this->get('http://ips-bloqueada.clinica.test/login')
        ->assertStatus(423)
        ->assertSee('Acceso suspendido temporalmente')
        ->assertDontSee('Mora 15 días');

    $this->get('http://ips-archivada.clinica.test/login')
        ->assertNotFound();
});

test('landlord_audit_logs is strictly immutable at both Eloquent and SQL trigger levels', function (): void {
    $operator = User::factory()->create();
    $operator->landlord_role = LandlordRole::SuperAdmin;
    $operator->save();

    $log = LandlordAuditLog::query()->create([
        'actor_user_id' => $operator->id,
        'target_tenant_id' => null,
        'source' => 'user',
        'action' => LandlordAuditAction::PlanCreate,
        'auditable_type' => 'saas_plan',
        'auditable_id' => '1',
        'metadata' => ['code' => 'pro'],
        'occurred_at' => now(),
    ]);

    expect(fn () => $log->update(['source' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);

    // Bypass de Eloquent directo en SQL también rechazado por triggers
    expect(fn () => DB::table('landlord_audit_logs')->where('id', $log->id)->update(['source' => 'tampered']))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('landlord_audit_logs')->where('id', $log->id)->delete())
        ->toThrow(QueryException::class);
});

test('clinica:create-landlord-admin creates and promotes landlord operators safely', function (): void {
    expect(Artisan::call('clinica:create-landlord-admin', [
        'email' => 'ops@clinica.test',
        '--name' => 'Operaciones Central',
        '--role' => 'operations',
    ]))->toBe(0);

    $user = User::query()->where('email', 'ops@clinica.test')->firstOrFail();

    expect($user->landlord_role)->toBe(LandlordRole::Operations)
        ->and($user->isLandlord())->toBeTrue()
        ->and($user->isLandlordSuperAdmin())->toBeFalse();

    // Rol inválido falla ordenadamente
    expect(Artisan::call('clinica:create-landlord-admin', [
        'email' => 'bad@clinica.test',
        '--role' => 'invalid_role',
    ]))->toBe(1);
});
