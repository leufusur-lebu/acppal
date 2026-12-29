<?php

namespace App\Support;

use App\Models\Vehiculo;

/**
 * Sesión del ingreso de proveedores: un vehículo aprobado, identificado por RUT y patente, sin cuenta.
 */
class PortalProveedor
{
    public static function iniciar(Vehiculo $vehiculo): void
    {
        session()->regenerate();
        session()->put('proveedor.vehiculo_id', $vehiculo->id);
    }

    /** Se consulta en cada petición: si la Administración retira la patente, el acceso termina de inmediato. */
    public static function vehiculo(): ?Vehiculo
    {
        $id = session('proveedor.vehiculo_id');

        return $id ? Vehiculo::query()->aprobados()->with('proveedor')->find($id) : null;
    }

    public static function salir(): void
    {
        session()->forget('proveedor.vehiculo_id');
    }
}
