<?php

namespace App\Services\Almacen;

use Carbon\CarbonInterface;

/**
 * Arma las tres líneas de REGISTRO de un traslado entre productos/almacenes, igual que el legacy
 * (docs/legacy/traslados.xlsx). Ejemplo: 2 NIU de 2080100000053 a 2080100000054, costo 3.4, precio 4.5:
 *
 *   NOREG 642955  "TRASLADO A Ajinomen Gallina Picante 50g"                      ULINK origen   CANTIDAD -2    MONTO -6.8
 *   NOREG 642956  "TRASLADO DE Ajinomen Gallina 50g"                             ULINK destino  CANTIDAD +2    MONTO +6.8
 *   NOREG 642957  "Dif. por traslado de productos 2080100000053 a 2080100000054" ULINK destino  CANTIDAD NULL  MONTO  0
 *   Las tres con DUAL 642955 (= NOREG de la línea 1) y TIPO_SESION 30.
 *
 * Valores tomados del Excel: PC = PV = costo (CUENTAS.PC), PU = PU_OR = precio de venta (CUENTAS.PU),
 * SUBTOTAL = MONTO, IGV 0.18 (NULL en la línea 3), UNIDAD del producto ('' en la línea 3),
 * PRODUCTO NULL y CODIGO_VENDEDOR vacío. La línea 3 absorbe la diferencia de valor para que el DUAL sume 0.
 * Clase pura (sin base de datos).
 */
class LineasTraslado
{
    /**
     * @param  array{LINK: string, DETALLE: ?string, UNIDAD: ?string, PC: mixed, PU: mixed}  $origen  fila de CUENTAS
     * @param  array{LINK: string, DETALLE: ?string, UNIDAD: ?string, PC: mixed, PU: mixed}  $destino  fila de CUENTAS
     * @param  array{tipo_sesion: int, igv: string|float}  $config  config('inventario.traslados')
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>} [origen, destino, diferencia]
     */
    public static function construir(
        array $origen,
        array $destino,
        string $cantidadOrigen,
        string $cantidadDestino,
        int $noregOrigen,
        int $noregDestino,
        int $noregDiferencia,
        string $usuario,
        CarbonInterface $fecha,
        array $config,
    ): array {
        $cantidadOrigen = LineasMovimiento::decimal($cantidadOrigen);
        $cantidadDestino = LineasMovimiento::decimal($cantidadDestino);
        $costoOrigen = LineasMovimiento::decimal((string) ($origen['PC'] ?? '0'));
        $costoDestino = LineasMovimiento::decimal((string) ($destino['PC'] ?? '0'));

        $montoOrigen = bcmul(bcmul($cantidadOrigen, $costoOrigen, 6), '-1', 6);
        $montoDestino = bcmul($cantidadDestino, $costoDestino, 6);
        $montoDiferencia = bcmul(bcadd($montoOrigen, $montoDestino, 6), '-1', 6);

        $linkOrigen = trim((string) $origen['LINK']);
        $linkDestino = trim((string) $destino['LINK']);
        $igv = LineasMovimiento::decimal((string) $config['igv']);

        // Columnas iguales en las tres líneas; el resto queda NULL (CALCULO, TIPOOPERACION, …).
        // FECHADETALLE y UNIDADPRODUCTO son COMPUTED BY: no se insertan.
        $comunes = [
            'FECHA' => $fecha->toDateString(),
            // NULL, no '': así UNIDADPRODUCTO (COMPUTED BY UNIDAD||' '||PRODUCTO||…) queda NULL como en el Excel.
            'PRODUCTO' => null,
            'CANCELADO' => 0,
            'RESTO' => 0,
            'TURNO' => 0,
            'TIPO_SESION' => (int) $config['tipo_sesion'],
            'NICK' => mb_substr($usuario, 0, 32),
            'CODIGO_VENDEDOR' => '',
            'RESPONSABLE' => '',
            'DUAL' => $noregOrigen,
            'NUMOP' => '',
            'ITEM' => 0,
            'ESPRODUCTO' => 1,
            'DNIATIENDE' => '',
            'DNIMEDICO' => '',
            'RCPNUMOP' => '',
            'REFERENCIA' => '',
            'CODIGOSUNAT' => '',
        ];

        $lineaOrigen = $comunes + self::valores($origen, $costoOrigen) + [
            'NOREG' => $noregOrigen,
            'DETALLE' => self::detalle('TRASLADO A '.trim((string) ($destino['DETALLE'] ?? ''))),
            'UNIDAD' => self::unidad($origen),
            'ULINK' => $linkOrigen,
            'CANTIDAD' => bcmul($cantidadOrigen, '-1', 6),
            'MONTO' => $montoOrigen,
            'SUBTOTAL' => $montoOrigen,
            'IGV' => $igv,
        ];

        $lineaDestino = $comunes + self::valores($destino, $costoDestino) + [
            'NOREG' => $noregDestino,
            'DETALLE' => self::detalle('TRASLADO DE '.trim((string) ($origen['DETALLE'] ?? ''))),
            'UNIDAD' => self::unidad($destino),
            'ULINK' => $linkDestino,
            'CANTIDAD' => $cantidadDestino,
            'MONTO' => $montoDestino,
            'SUBTOTAL' => $montoDestino,
            'IGV' => $igv,
        ];

        $lineaDiferencia = $comunes + self::valores($destino, $costoDestino) + [
            'NOREG' => $noregDiferencia,
            'DETALLE' => self::detalle("Dif. por traslado de productos $linkOrigen a $linkDestino"),
            'UNIDAD' => '',
            'ULINK' => $linkDestino,
            'CANTIDAD' => null,
            'MONTO' => $montoDiferencia,
            'SUBTOTAL' => $montoDiferencia,
            'IGV' => null,
        ];

        return [$lineaOrigen, $lineaDestino, $lineaDiferencia];
    }

    /** PC = PV = costo; PU = PU_OR = precio de venta del producto (CUENTAS.PU). */
    private static function valores(array $producto, string $costo): array
    {
        $precio = LineasMovimiento::decimal((string) ($producto['PU'] ?? '0'));

        return ['PC' => $costo, 'PV' => $costo, 'PU' => $precio, 'PU_OR' => $precio];
    }

    private static function unidad(array $producto): string
    {
        return mb_substr(trim((string) ($producto['UNIDAD'] ?? '')), 0, 18);
    }

    private static function detalle(string $texto): string
    {
        return mb_substr($texto, 0, LineasSalidaEntrada::LARGO_DETALLE);
    }
}
