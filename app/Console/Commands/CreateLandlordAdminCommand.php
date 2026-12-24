<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\LandlordRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateLandlordAdminCommand extends Command
{
    protected $signature = 'clinica:create-landlord-admin
        {email : Correo corporativo del operador Landlord}
        {--name=Operador Landlord : Nombre completo del operador}
        {--role=superadmin : Rol Landlord (superadmin | operations | auditor)}
        {--reset-password : Regenera contraseña aleatoria si el usuario ya existe}';

    protected $description = 'Crea o promueve un usuario operador del Panel Landlord central con contraseña aleatoria de 24 caracteres.';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        $roleValue = Str::lower(trim((string) $this->option('role')));
        $resetPassword = (bool) $this->option('reset-password');

        $validator = Validator::make(
            ['email' => $email, 'role' => $roleValue],
            [
                'email' => ['required', 'email'],
                'role' => ['required', Rule::enum(LandlordRole::class)],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = LandlordRole::from($roleValue);
        $generatedPassword = null;

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $generatedPassword = Str::password(24);
            $user = User::query()->create([
                'name' => $name !== '' ? $name : 'Operador Landlord',
                'email' => $email,
                'password' => Hash::make($generatedPassword),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        } elseif ($resetPassword) {
            $generatedPassword = Str::password(24);
            $user->update([
                'password' => Hash::make($generatedPassword),
            ]);
        }

        $user->landlord_role = $role;
        $user->save();

        $this->info(sprintf('Operador Landlord configurado: %s (%s · ID #%d)', $user->email, $role->label(), $user->id));

        if ($generatedPassword !== null) {
            $this->warn('Copie esta contraseña ahora; no volverá a mostrarse ni queda registrada en logs:');
            $this->line($generatedPassword);
        } else {
            $this->info('El usuario ya existía; se conservó su contraseña actual (use --reset-password para regenerarla).');
        }

        return self::SUCCESS;
    }
}
