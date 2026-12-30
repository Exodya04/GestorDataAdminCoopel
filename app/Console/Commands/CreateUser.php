<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Alta de usuarios. El registro público está apagado (config/fortify.php): solo quien tiene acceso al servidor
 * puede crear cuentas. Todas sirven para escanear; el panel enseña los escaneos de todos y se da aparte.
 * Con el correo de una cuenta que ya existe, la actualiza: es la forma de cambiar una contraseña olvidada.
 */
#[Signature('usuarios:crear {--name= : Nombre} {--email= : Correo} {--panel : También ve en el panel los escaneos de todos}')]
#[Description('Crea un usuario para escanear (o también ver el panel), o le cambia la contraseña si ya existe')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Nombre', required: true);
        $email = $this->option('email') ?: text('Correo', required: true);

        $user = User::firstWhere('email', $email) ?? new User;
        if ($user->exists && ! confirm("{$email} ya tiene cuenta. ¿Cambiarle la contraseña?", default: false, yes: 'Sí', no: 'No')) {
            return self::FAILURE;
        }

        $password = password('Contraseña (mínimo 8 caracteres)', required: true);
        $confirmation = password('Confirma la contraseña', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', Password::default(), 'confirmed'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $admin = $this->option('panel') || confirm('¿Puede ver en el panel los escaneos de todos?', default: (bool) $user->is_admin, yes: 'Sí', no: 'No');
        $done = $user->exists ? 'actualizado' : 'creado';

        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => $admin,
        ])->save();

        $this->components->info("Usuario {$email} {$done}: puede escanear".($admin ? ' y ver el panel.' : '.'));

        return self::SUCCESS;
    }
}
