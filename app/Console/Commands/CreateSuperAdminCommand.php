<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'clinica:create-superadmin
        {email : Correo corporativo del administrador IPS}
        {--tenant= : Subdominio del tenant/clínica existente}
        {--name=Administrador IPS : Nombre completo del usuario}
        {--reset-password : Regenera contraseña aleatoria si el usuario ya existe}';

    protected $description = 'Crea o asigna rol AdminIps en un tenant usando contraseña aleatoria de 24 caracteres mostrada una sola vez';

    public function handle(TenantContext $tenantContext, RecordAuditLogAction $auditLog): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        $subdomain = Str::lower(trim((string) ($this->option('tenant') ?? '')));
        $resetPassword = (bool) $this->option('reset-password');

        $validator = Validator::make(
            ['email' => $email, 'subdomain' => $subdomain],
            ['email' => ['required', 'email'], 'subdomain' => ['required', 'string']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('subdomain', $subdomain)->first();

        if (! $tenant instanceof Tenant) {
            $this->error(sprintf('No existe una clínica con subdominio "%s".', $subdomain));

            return self::FAILURE;
        }

        $generatedPassword = null;

        $user = DB::transaction(function () use (
            $email,
            $name,
            $resetPassword,
            $tenant,
            $tenantContext,
            $auditLog,
            &$generatedPassword,
        ): User {
            $existing = User::query()->where('email', $email)->first();

            if (! $existing instanceof User) {
                $generatedPassword = Str::password(24);
                $account = User::query()->create([
                    'name' => $name !== '' ? $name : 'Administrador IPS',
                    'email' => $email,
                    'password' => Hash::make($generatedPassword),
                    'email_verified_at' => now(),
                ]);
                $auditAction = AuditAction::Create;
            } else {
                $account = $existing;
                if ($resetPassword) {
                    $generatedPassword = Str::password(24);
                    $account->update([
                        'password' => Hash::make($generatedPassword),
                    ]);
                }
                $auditAction = AuditAction::Update;
            }

            $tenant->users()->syncWithoutDetaching([
                $account->id => ['is_active' => true],
            ]);

            (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

            $tenantContext->runForTenant($tenant, function () use ($account, $tenant, $auditLog, $auditAction): void {
                $account->assignRole(ClinicRole::AdminIps->value);

                $auditLog->handle(
                    action: $auditAction,
                    auditable: $account,
                    actor: $account,
                    metadata: ['provisioned_role' => ClinicRole::AdminIps->value],
                    tenantId: $tenant->id,
                );
            });

            return $account;
        });

        $this->info(sprintf('Administrador configurado para "%s" (ID #%d).', $tenant->subdomain, $user->id));

        if ($generatedPassword !== null) {
            $this->warn('Copie esta contraseña ahora; no volverá a mostrarse ni queda registrada en logs:');
            $this->line($generatedPassword);
        } else {
            $this->info('El usuario ya existía; se conservó su contraseña actual (use --reset-password para regenerarla).');
        }

        return self::SUCCESS;
    }
}
