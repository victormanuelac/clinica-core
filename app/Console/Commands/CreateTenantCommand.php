<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenancy\ProvisionTenantAction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateTenantCommand extends Command
{
    protected $signature = 'clinica:create-tenant
        {name : Nombre comercial de la clínica o IPS}
        {subdomain : Subdominio único del tenant (ej. clinica-norte)}
        {adminEmail : Correo electrónico del Administrador IPS inicial}
        {--nit= : NIT institucional de la IPS (obligatorio, ej. 901234567-8)}
        {--reps= : Código de habilitación REPS (12 dígitos)}
        {--admin-name=Administrador IPS : Nombre del usuario administrador}';

    protected $description = 'Aprovisiona una nueva clínica multi-tenant (HU-01) con roles Spatie teams y usuario AdminIps inicial.';

    public function handle(ProvisionTenantAction $provisioner): int
    {
        $name = trim((string) $this->argument('name'));
        $subdomain = strtolower(trim((string) $this->argument('subdomain')));
        $adminEmail = strtolower(trim((string) $this->argument('adminEmail')));
        $adminName = trim((string) $this->option('admin-name'));
        $rawNit = $this->option('nit');
        $nit = is_string($rawNit) ? trim($rawNit) : '';
        $reps = $this->option('reps');

        if ($name === '' || $subdomain === '' || ! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $this->error('Debe indicar nombre, subdominio y un correo válido para el administrador.');

            return self::FAILURE;
        }

        if ($nit === '') {
            $this->error('Debe indicar el NIT institucional mediante --nit= (ej. --nit=901234567-8).');

            return self::FAILURE;
        }

        if (Tenant::query()->where('subdomain', $subdomain)->exists()) {
            $this->error(sprintf('Ya existe una clínica registrada con el subdominio "%s".', $subdomain));

            return self::FAILURE;
        }

        $generatedPassword = null;
        $admin = User::query()->where('email', $adminEmail)->first();

        if (! $admin instanceof User) {
            $generatedPassword = Str::password(24);
            $admin = User::query()->create([
                'name' => $adminName !== '' ? $adminName : 'Administrador IPS',
                'email' => $adminEmail,
                'password' => Hash::make($generatedPassword),
                'email_verified_at' => now(),
            ]);
        }

        $tenant = $provisioner->handle([
            'name' => $name,
            'subdomain' => $subdomain,
            'nit' => $nit,
            'reps_code' => is_string($reps) && trim($reps) !== '' ? trim($reps) : null,
        ], $admin);

        $this->info(sprintf('Clínica aprovisionada: %s (%s.%s)', $tenant->name, $tenant->subdomain, (string) config('tenancy.base_domain')));
        $this->line(sprintf('Administrador IPS: %s', $admin->email));

        if ($generatedPassword !== null) {
            $this->warn('Contraseña inicial generada (cópiela ahora, no volverá a mostrarse): '.$generatedPassword);
        }

        return self::SUCCESS;
    }
}
