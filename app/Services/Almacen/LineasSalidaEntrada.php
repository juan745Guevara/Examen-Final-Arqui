<?php

namespace App\Services\Almacen;

use Carbon\CarbonInterface;

/**
 * Arma las dos líneas de REGISTRO de un ítem de entrada/salida, igual que el sistema legacy
 * (docs/legacy/salidas.xlsx). Ejemplo: salida por Merma de 4 NIU, costo 1.2, Doc Nº123456:
 *
 *   NOREG 642953  "Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 7401005914546;"  ULINK 593109         CANTIDAD +4  MONTO +4.8
 *   NOREG 642954  "Stock Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 74010059"  ULINK 2080100000005  CANTIDAD -4  MONTO -4.8
 *   Ambas con DUAL 642952 (número propio de GENNROREG pedido antes de las líneas).
 *
 * Una entrada lleva los signos invertidos (producto +, contrapartida −). Las líneas suman cero.
 * Clase pura (sin base de datos).
 */
class LineasSalidaEntrada
{
    public const SALIDA = 'salida';

    public const ENTRADA = 'entrada';

    /** REGISTRO.DETALLE se corta a 64 caracteres, como el legacy. */
    public const LARGO_DETALLE = 64;

    /**
     * @param  string  $sentido  self::SALIDA o self::ENTRADA
     * @param  array{etiqueta: string, cuenta: string}  $tipo  tipo de movimiento (config inventario.movimientos)
     * @param  array{LINK: string, PRODUCTO: ?string, UNIDAD: ?string, PC: mixed}  $producto  fila de CUENTAS
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [contrapartida, producto]
     */
    public static function construir(
        string $sentido,
        array $tipo,
        string $glosa,
        string $documento,
        array $producto,
        string $cantidad,
        int $dual,
        int $noregContrapartida,
        int $noregProducto,
        string $usuario,
        CarbonInterface $fecha,
    ): array {
        if (! in_array($sentido, [self::SALIDA, self::ENTRADA], true)) {
            throw new \InvalidArgumentException("Sentido de movimiento inválido: $sentido");
        }

        $cantidad = LineasMovimiento::decimal($cantidad);
        $costo = LineasMovimiento::decimal((string) ($producto['PC'] ?? '0'));
        $monto = bcmul($cantidad, $costo, 6);

        $detalle = self::detalle($tipo['etiqueta'], $glosa, $documento, $cantidad, $producto);

        // Salida: el producto baja (−) y la cuenta del tipo sube (+). Entrada: al revés.
        $signoProducto = $sentido === self::SALIDA ? '-1' : '1';
        $cantidadProducto = bcmul($cantidad, $signoProducto, 6);
        $montoProducto = bcmul($monto, $signoProducto, 6);

        // Columnas que el legacy llena igual en ambas líneas; el resto queda NULL.
        // FECHADETALLE y UNIDADPRODUCTO son COMPUTED BY: no se insertan.
        $comunes = [
            'FECHA' => $fecha->toDateString(),
            'UNIDAD' => self::corto(trim((string) ($producto['UNIDAD'] ?? '')), 18),
            'PRODUCTO' => self::corto($producto['PRODUCTO'] ?? null, 18),
            'CALCULO' => 0,
            'CANCELADO' => 0,
            'TURNO' => 0,
            'TIPO_SESION' => 3,
            'NICK' => self::corto($usuario, 32),
            'CODIGO_VENDEDOR' => self::corto($usuario, 36),
            'RESPONSABLE' => '',
            'NUMOP' => '',
            'DUAL' => $dual,
            'PC' => $costo,
            'PV' => $costo,
        ];

        $contrapartida = $comunes + [
            'NOREG' => $noregContrapartida,
            'DETALLE' => self::corto($detalle, self::LARGO_DETALLE),
            'ULINK' => $tipo['cuenta'],
            'CANTIDAD' => bcmul($cantidadProducto, '-1', 6),
            'MONTO' => bcmul($montoProducto, '-1', 6),
        ];

        $lineaProducto = $comunes + [
            'NOREG' => $noregProducto,
            'DETALLE' => self::corto('Stock '.$detalle, self::LARGO_DETALLE),
            'ULINK' => $producto['LINK'],
            'CANTIDAD' => $cantidadProducto,
            'MONTO' => $montoProducto,
        ];

        return [$contrapartida, $lineaProducto];
    }

    /**
     * "<Tipo> <glosa> Doc Nº<doc>; <n> <UNIDAD> <PRODUCTO>;" sin cortar.
     * Se concatena tal cual, como el legacy (glosa vacía deja doble espacio).
     */
    public static function detalle(string $tipo, string $glosa, string $documento, string $cantidad, array $producto): string
    {
        $unidad = trim((string) ($producto['UNIDAD'] ?? ''));
        $codigo = trim((string) ($producto['PRODUCTO'] ?? '')) ?: trim((string) $producto['LINK']);

        return trim($tipo).' '.trim($glosa).' Doc Nº'.trim($documento).'; '
            .LineasMovimiento::texto($cantidad).' '.trim("$unidad $codigo").';';
    }

    private static function corto(?string $texto, int $largo): ?string
    {
        return $texto === null ? null : mb_substr($texto, 0, $largo);
    }
}
