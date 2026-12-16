<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Embarcacion;
use App\Models\Persona;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos de demostración. Cuentas (contraseña "password"): capitania@, administracion@ y proveedor@acppal.test.
     * En el portal público se puede probar con el RUT 11.111.111-1 (armador de LEB-0001).
     */
    public function run(): void
    {
        $proveedor = Proveedor::create([
            'razon_social' => 'Combustibles del Sur Ltda.',
            'rut' => '76.123.456-0',
            'telefono' => '+56912345678',
            'sec_numero' => 'SEC-00001',
            'sec_vence' => now()->addYear()->toDateString(),
        ]);

        User::factory()->conRol(Rol::Capitania)->create(['name' => 'Capitanía de Puerto de Lebu', 'email' => 'capitania@acppal.test']);
        User::factory()->conRol(Rol::Administracion)->create(['name' => 'Administración del Puerto', 'email' => 'administracion@acppal.test']);
        User::factory()->proveedorDe($proveedor)->create(['name' => 'Proveedor Demo', 'email' => 'proveedor@acppal.test']);

        $embarcacion = Embarcacion::create(['matricula' => 'LEB-0001', 'nombre' => 'Don Lucho', 'senal_llamada' => 'CA1234']);
        Persona::create(['rut' => '11.111.111-1', 'nombre' => 'Armador Demo'])->vincular($embarcacion, Rol::Armador);
    }
}
