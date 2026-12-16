<?php

namespace App\Support;

use App\Rules\RutValido;

/**
 * Utilidades para RUT chileno. Se guarda siempre con formato 12.345.678-9.
 */
class Rut
{
    /** Normaliza lo que escriba la persona (con o sin puntos ni guion). Devuelve null si no es válido. */
    public static function normalizar(?string $valor): ?string
    {
        $limpio = strtoupper(preg_replace('/[^0-9kK]/', '', (string) $valor));

        if (strlen($limpio) < 2 || strlen($limpio) > 9) {
            return null;
        }

        $numero = ltrim(substr($limpio, 0, -1), '0');
        $digito = substr($limpio, -1);

        if ($numero === '' || ! ctype_digit($numero) || RutValido::digitoVerificador($numero) !== $digito) {
            return null;
        }

        return number_format((int) $numero, 0, '', '.').'-'.$digito;
    }

    /** Genera un RUT válido a partir de un número (para factories y seeders). */
    public static function desdeNumero(int $numero): string
    {
        return number_format($numero, 0, '', '.').'-'.RutValido::digitoVerificador((string) $numero);
    }
}
