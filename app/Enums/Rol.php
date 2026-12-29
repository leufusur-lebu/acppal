<?php

namespace App\Enums;

/**
 * Roles que intervienen en una faena.
 *
 * Armador y capitán no tienen cuenta: se identifican con su RUT en el portal público
 * y su rol es la calidad con que están vinculados a la embarcación.
 * El proveedor ingresa con el RUT de la empresa y la patente de un vehículo aprobado; las cuentas de
 * proveedor creadas antes siguen funcionando, pero ya no se crean nuevas.
 * Capitanía y Administración ingresan con usuario y contraseña.
 */
enum Rol: string
{
    case Armador = 'armador';
    case Capitan = 'capitan';
    case Capitania = 'capitania';
    case Administracion = 'administracion';
    case Proveedor = 'proveedor';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Armador => 'Armador',
            self::Capitan => 'Capitán o patrón',
            self::Capitania => 'Autoridad Marítima (Capitanía)',
            self::Administracion => 'Administración del puerto',
            self::Proveedor => 'Proveedor de combustible',
        };
    }

    /** Roles que solicitan desde el portal público. */
    public function esSolicitante(): bool
    {
        return in_array($this, [self::Armador, self::Capitan], true);
    }

    /** Roles con cuenta que ven todas las solicitudes. */
    public function veTodo(): bool
    {
        return in_array($this, [self::Capitania, self::Administracion], true);
    }

    /** @return list<self> */
    public static function solicitantes(): array
    {
        return [self::Armador, self::Capitan];
    }

    /**
     * Roles para los que se crean cuentas.
     *
     * @return list<self>
     */
    public static function conCuenta(): array
    {
        return [self::Capitania, self::Administracion];
    }
}
