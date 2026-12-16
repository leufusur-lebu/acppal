<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos de demostración: un usuario por rol (contraseña "password").
     */
    public function run(): void
    {
        $proveedor = Proveedor::create([
            'razon_social' => 'Combustibles del Sur Ltda.',
            'rut' => '76.123.456-7',
            'telefono' => '+56912345678',
            'sec_numero' => 'SEC-00001',
            'sec_vence' => now()->addYear()->toDateString(),
        ]);

        $armador = User::factory()->conRol(Rol::Armador)->create(['name' => 'Armador Demo', 'email' => 'armador@acppal.test']);
        $capitan = User::factory()->conRol(Rol::Capitan)->create(['name' => 'Capitán Demo', 'email' => 'capitan@acppal.test']);
        User::factory()->conRol(Rol::Capitania)->create(['name' => 'Capitanía de Puerto de Lebu', 'email' => 'capitania@acppal.test']);
        User::factory()->conRol(Rol::Administracion)->create(['name' => 'Administración del Puerto', 'email' => 'administracion@acppal.test']);
        User::factory()->proveedorDe($proveedor)->create(['name' => 'Proveedor Demo', 'email' => 'proveedor@acppal.test']);

        $embarcacion = Embarcacion::create([
            'nombre' => 'Don Lucho',
            'senal_llamada' => 'CA1234',
            'matricula' => 'LEB-0001',
            'armador_id' => $armador->id,
        ]);
        $embarcacion->capitanes()->attach($capitan);
    }
}
