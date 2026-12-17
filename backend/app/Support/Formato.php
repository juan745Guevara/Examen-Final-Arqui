<?php

namespace App\Support;

/**
 * Formato de números para las vistas. Firebird devuelve NUMERIC como texto ("42.372500").
 */
class Formato
{
    public static function numero(mixed $valor, int $decimales = 2): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return number_format((float) $valor, $decimales, '.', ',');
    }

    /** Cantidad sin ceros decimales innecesarios: 25.000000 → 25, 1.250000 → 1.25. */
    public static function cantidad(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        $texto = number_format((float) $valor, 4, '.', ',');

        return rtrim(rtrim($texto, '0'), '.');
    }
}
