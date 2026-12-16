<?php

namespace App\Enums;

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

    /** Roles que pueden crear y enviar solicitudes. */
    public function esSolicitante(): bool
    {
        return in_array($this, [self::Armador, self::Capitan], true);
    }

    /** Roles que ven todas las solicitudes. */
    public function veTodo(): bool
    {
        return in_array($this, [self::Capitania, self::Administracion], true);
    }
}
