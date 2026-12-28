<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Alta de usuarios del panel. El registro público está apagado (config/fortify.php):
 * solo quien tiene acceso al servidor puede crear cuentas que ven los escaneos.
 */
#[Signature('usuarios:crear {--name= : Nombre} {--email= : Correo}')]
#[Description('Crea un usuario que puede entrar al panel de escaneos')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Nombre', required: true);
        $email = $this->option('email') ?: text('Correo', required: true);
        $password = password('Contraseña (mínimo 8 caracteres)', required: true);
        $confirmation = password('Confirma la contraseña', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
                'password' => ['required', 'string', Password::default(), 'confirmed'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
        ]);

        $this->components->info("Usuario {$email} creado.");

        return self::SUCCESS;
    }
}
