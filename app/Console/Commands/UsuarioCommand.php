<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class UsuarioCommand extends Command
{
    protected $signature = 'comedor:usuario {correo} {nombre}';

    protected $description = 'Crea un usuario del panel (pide la contraseña sin mostrarla)';

    public function handle(): int
    {
        $datos = [
            'name' => $this->argument('nombre'),
            'email' => mb_strtolower($this->argument('correo')),
            'password' => $this->secret('Contraseña'),
            'password_confirmation' => $this->secret('Repita la contraseña'),
        ];

        $validador = Validator::make($datos, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $usuario = new User($validador->safe(['name', 'email', 'password']));
        $usuario->forceFill(['email_verified_at' => now()]);
        $usuario->save();

        $this->info('Usuario creado. Ya puede entrar al panel.');

        return self::SUCCESS;
    }
}
