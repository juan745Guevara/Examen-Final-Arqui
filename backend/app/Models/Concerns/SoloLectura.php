<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Impide grabar o borrar desde Eloquent.
 *
 * CUENTAS y REGISTRO tienen triggers que recalculan saldos (MONTO) y stock
 * (CANTIDAD). Hasta definir las reglas de escritura, estos modelos son de solo lectura.
 */
trait SoloLectura
{
    public static function bootSoloLectura(): void
    {
        $bloquear = static function ($modelo): never {
            throw new LogicException(class_basename($modelo).' es de solo lectura.');
        };

        static::saving($bloquear);
        static::deleting($bloquear);
    }
}
