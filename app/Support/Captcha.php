<?php

namespace App\Support;

/**
 * Captcha propio y simple (suma de dos números), guardado en la sesión.
 * No depende de servicios externos; se puede reemplazar por Cloudflare Turnstile o reCAPTCHA.
 */
class Captcha
{
    public static function nueva(): string
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        session()->put('portal.captcha', $a + $b);

        return "¿Cuánto es {$a} + {$b}?";
    }

    public static function verificar(mixed $respuesta): bool
    {
        $esperada = session()->pull('portal.captcha');

        return $esperada !== null && is_numeric($respuesta) && (int) $respuesta === $esperada;
    }
}
