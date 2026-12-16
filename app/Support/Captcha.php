<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Captcha del portal público.
 *
 * Con TURNSTILE_SITE_KEY y TURNSTILE_SECRET_KEY configuradas usa Cloudflare Turnstile.
 * Sin ellas usa una suma simple guardada en la sesión (sirve para desarrollo y pruebas).
 */
class Captcha
{
    public static function usaTurnstile(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /** Prepara una nueva verificación. Devuelve la pregunta de la suma, o null si se usa Turnstile. */
    public static function nueva(): ?string
    {
        if (self::usaTurnstile()) {
            return null;
        }

        $a = random_int(1, 9);
        $b = random_int(1, 9);
        session()->put('portal.captcha', $a + $b);

        return "¿Cuánto es {$a} + {$b}?";
    }

    /** Verifica la respuesta: el resultado de la suma o el token de Turnstile. Cada respuesta sirve una sola vez. */
    public static function verificar(mixed $respuesta): bool
    {
        if (self::usaTurnstile()) {
            return self::verificarTurnstile((string) $respuesta);
        }

        $esperada = session()->pull('portal.captcha');

        return $esperada !== null && is_numeric($respuesta) && (int) $respuesta === $esperada;
    }

    private static function verificarTurnstile(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        try {
            return Http::asForm()->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => request()->ip(),
                ])
                ->json('success') === true;
        } catch (Throwable) {
            return false;
        }
    }
}
