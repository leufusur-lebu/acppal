<?php

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

// Crea la primera cuenta de Administración en un servidor nuevo; las demás se crean desde la pantalla Cuentas.
Artisan::command('acppal:crear-admin {email} {nombre}', function (string $email, string $nombre) {
    $validador = Validator::make(['email' => $email], ['email' => ['required', 'email', 'unique:users,email']]);

    if ($validador->fails()) {
        $this->error($validador->errors()->first('email'));

        return 1;
    }

    $clave = Str::password(12, symbols: false);
    User::create([
        'name' => $nombre,
        'email' => $email,
        'password' => $clave,
        'rol' => Rol::Administracion,
        'email_verified_at' => now(),
    ]);

    $this->info("Cuenta de Administración creada para {$email}.");
    $this->line("Contraseña temporal: {$clave}");

    return 0;
})->purpose('Crear una cuenta de Administración del puerto');
