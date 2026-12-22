<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('admin ips can create, edit, filter and toggle users with tenant-scoped roles and audit trail', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-users']);
    $admin = User::factory()->create(['name' => 'Admin Sede']);
    $tenant->users()->attach($admin->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $tenant): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $this->actingAs($admin);

        // Crear nuevo usuario con roles Recepción + Facturador
        Livewire::test('pages::users.index')
            ->call('startCreate')
            ->set('name', 'Lucía Ramírez')
            ->set('email', 'Lucia.Ramirez@IPS.test')
            ->set('password', 'ClaveSegura2026!')
            ->set('roles', [ClinicRole::Recepcion->value, ClinicRole::Facturador->value])
            ->set('is_active', true)
            ->call('saveUser')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'lucia.ramirez@ips.test')->first();
        expect($created)->not->toBeNull()
            ->and(Hash::check('ClaveSegura2026!', $created->password))->toBeTrue()
            ->and($created->belongsToTenant($tenant))->toBeTrue();

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
        expect($created->hasRole(ClinicRole::Recepcion->value))->toBeTrue()
            ->and($created->hasRole(ClinicRole::Facturador->value))->toBeTrue();

        // Editar usuario manteniendo contraseña vacía y cambiando rol a Auditor
        Livewire::test('pages::users.index')
            ->call('startEdit', $created->id)
            ->set('name', 'Lucía Ramírez Editada')
            ->set('password', '')
            ->set('roles', [ClinicRole::Auditor->value])
            ->call('saveUser')
            ->assertHasNoErrors();

        $created->refresh();
        $created->unsetRelation('roles');
        expect($created->name)->toBe('Lucía Ramírez Editada')
            ->and(Hash::check('ClaveSegura2026!', $created->password))->toBeTrue()
            ->and($created->hasRole(ClinicRole::Auditor->value))->toBeTrue()
            ->and($created->hasRole(ClinicRole::Recepcion->value))->toBeFalse();

        // Inactivar y reactivar en la sede
        Livewire::test('pages::users.index')
            ->call('toggleStatus', $created->id)
            ->assertHasNoErrors();

        expect($created->belongsToTenant($tenant))->toBeFalse();

        Livewire::test('pages::users.index')
            ->call('toggleStatus', $created->id)
            ->assertHasNoErrors();

        expect($created->belongsToTenant($tenant))->toBeTrue();

        // No puede quitarse su propio rol de Admin IPS ni inactivarse a sí mismo
        Livewire::test('pages::users.index')
            ->call('startEdit', $admin->id)
            ->set('roles', [ClinicRole::Recepcion->value])
            ->call('saveUser')
            ->assertHasErrors(['roles'])
            ->set('roles', [ClinicRole::AdminIps->value])
            ->set('is_active', false)
            ->call('saveUser')
            ->assertHasErrors(['is_active']);

        // Verificar auditoría sin secretos
        $audit = AuditLog::query()
            ->where('auditable_type', User::class)
            ->where('auditable_id', $created->id)
            ->where('action', AuditAction::Create)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata)->not->toHaveKey('password');
    });

    $this->actingAs($admin)
        ->get('http://ips-users.clinica.test/usuarios')
        ->assertOk()
        ->assertSee('Lucía Ramírez Editada');
});

test('users crud enforces rbac and strict multi-tenant isolation', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-usr-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-usr-b']);

    $adminA = User::factory()->create(['name' => 'Admin A']);
    $receptionA = User::factory()->create(['name' => 'Recepción A']);
    $userB = User::factory()->create(['name' => 'Usuario Exclusivo B', 'email' => 'exclusivob@ips.test']);

    $tenantA->users()->attach([$adminA->id, $receptionA->id], ['is_active' => true]);
    $tenantB->users()->attach($userB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($adminA, $receptionA, $userB): void {
        $adminA->assignRole(ClinicRole::AdminIps->value);
        $receptionA->assignRole(ClinicRole::Recepcion->value);

        // Recepción no tiene acceso al CRUD de usuarios
        $this->actingAs($receptionA);
        Livewire::test('pages::users.index')
            ->assertForbidden();

        // Admin A no ve ni puede editar usuarios que pertenecen solo al Tenant B
        $this->actingAs($adminA);
        Livewire::test('pages::users.index')
            ->assertOk()
            ->assertSee('Recepción A')
            ->assertDontSee('Usuario Exclusivo B');

        Livewire::test('pages::users.index')
            ->call('startEdit', $userB->id)
            ->assertNotFound();

        Livewire::test('pages::users.index')
            ->call('toggleStatus', $userB->id)
            ->assertNotFound();
    });
});
