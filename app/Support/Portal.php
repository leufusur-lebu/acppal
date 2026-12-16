<?php

namespace App\Support;

use App\Models\Embarcacion;
use App\Models\Persona;

/**
 * Sesión del portal público: armador o capitán identificado por RUT, sin cuenta.
 */
class Portal
{
    public static function iniciar(Persona $persona, ?Embarcacion $embarcacion = null): void
    {
        session()->put('portal.persona_id', $persona->id);
        session()->put('portal.embarcacion_id', $embarcacion?->id);
    }

    public static function persona(): ?Persona
    {
        $id = session('portal.persona_id');

        return $id ? Persona::find($id) : null;
    }

    /** Embarcación elegida para la nueva solicitud, si sigue vinculada a la persona. */
    public static function embarcacion(Persona $persona): ?Embarcacion
    {
        $id = session('portal.embarcacion_id');

        return $id ? $persona->embarcaciones()->whereKey($id)->first() : null;
    }

    public static function salir(): void
    {
        session()->forget(['portal.persona_id', 'portal.embarcacion_id', 'portal.captcha']);
    }
}
