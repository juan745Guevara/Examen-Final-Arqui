<?php

namespace App\Services\Almacen;

use App\Models\Cuenta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

/**
 * Lee y bloquea (SELECT ... WITH LOCK) un producto de almacén de CUENTAS hasta el fin de la transacción.
 * Producto de almacén = ESPRODUCTO 1 y ULINK = un almacén (cuenta hija de config inventario.cuenta_almacenes).
 *
 * Sin ambigüedad según el tipo del valor:
 *   - texto  ("2080100000054") → CUENTAS.LINK, lo que envían las vistas;
 *   - entero (1364)            → CUENTAS.NOREG, lo que devuelve /productos/buscar.
 * (Un LINK como "593109" podría coincidir con el NOREG de otro registro, por eso no se prueba uno y luego el otro.)
 */
class ProductoAlmacen
{
    /** Máximo de INTEGER en Firebird: un valor mayor no puede ser NOREG. */
    private const MAX_NOREG = 2147483647;

    private const COLUMNAS = 'NOREG, LINK, ULINK, DETALLE, PRODUCTO, UNIDAD, PC, PU, CANTIDAD, ESPRODUCTO';

    /**
     * @param  string  $campo  clave del error de validación (p. ej. "items.0.producto" u "origen")
     * @param  string|null  $almacen  si se indica, el producto debe pertenecer a ese almacén (CUENTAS.ULINK)
     *
     * @throws ValidationException si no existe, no es producto o no es del almacén
     */
    public static function bloquear(ConnectionInterface $conexion, int|string $identificador, string $campo, ?string $almacen = null): array
    {
        if (is_int($identificador)) {
            $fila = $identificador > 0 && $identificador <= self::MAX_NOREG
                ? $conexion->selectOne('SELECT '.self::COLUMNAS.' FROM CUENTAS WHERE NOREG = ? WITH LOCK', [$identificador])
                : null;
        } else {
            $identificador = trim($identificador);
            $fila = $identificador !== '' && mb_strlen($identificador) <= Cuenta::LARGO_LINK
                ? $conexion->selectOne('SELECT '.self::COLUMNAS.' FROM CUENTAS WHERE LINK = ? WITH LOCK', [$identificador])
                : null;
        }

        // ESPRODUCTO = 1 no basta: en el legacy hay cuentas contables marcadas así (593109 Mermas, 3707).
        // Un producto de almacén además cuelga de un almacén (cuenta hija de 208).
        if (! $fila || (int) $fila->ESPRODUCTO !== Cuenta::TIPO_PRODUCTO || ! self::esAlmacen($conexion, (string) $fila->ULINK)) {
            throw ValidationException::withMessages([
                $campo => 'El producto seleccionado no existe o no es un producto.',
            ]);
        }

        if ($almacen !== null && $almacen !== '' && trim((string) $fila->ULINK) !== trim($almacen)) {
            throw ValidationException::withMessages([
                $campo => sprintf('El producto %s no pertenece al almacén %s.', trim((string) $fila->DETALLE), trim($almacen)),
            ]);
        }

        return (array) $fila;
    }

    private static function esAlmacen(ConnectionInterface $conexion, string $link): bool
    {
        return $conexion->table('CUENTAS')
            ->where('ULINK', config('inventario.cuenta_almacenes'))
            ->where('LINK', trim($link))
            ->exists();
    }
}
