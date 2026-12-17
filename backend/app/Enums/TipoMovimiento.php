<?php

namespace App\Enums;

/**
 * Ajustes de almacén que graba el sistema actual en REGISTRO (TIPO_SESION = 3).
 */
enum TipoMovimiento: string
{
    /** Baja de stock: "Salidas" / "Stock Salidas". */
    case Salida = 'salida';

    /** Alta de stock: "Sobrantes" / "Stock Sobrantes". */
    case Sobrante = 'sobrante';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Salida => 'Salida (baja de stock)',
            self::Sobrante => 'Sobrante (ingreso de stock)',
        };
    }

    /** Signo de la variación de stock del producto. */
    public function signoStock(): int
    {
        return $this === self::Salida ? -1 : 1;
    }

    /** Prefijo de DETALLE en la línea de contrapartida. */
    public function prefijo(): string
    {
        return $this === self::Salida ? 'Salidas' : 'Sobrantes';
    }
}
