<?php

namespace App\Services\Almacen;

use App\Enums\TipoMovimiento;
use Carbon\CarbonInterface;

/**
 * Arma las dos líneas de REGISTRO de un ajuste de almacén, con el mismo formato que el sistema actual.
 *
 * Ejemplo de salida de 5 unidades (PC 1.233):
 *   Salidas  5 NIU 7753480000130;        ULINK 5932       CANTIDAD +5  MONTO +6.165
 *   Stock Salidas  5 NIU 7753480000130;  ULINK producto   CANTIDAD -5  MONTO -6.165
 *
 * Las dos líneas suman cero; los triggers RECALCULO_R_* actualizan el stock y el saldo en CUENTAS.
 * Clase pura (sin base de datos) para poder probarla de forma unitaria.
 */
class LineasMovimiento
{
    /**
     * @param  array{LINK: string, PRODUCTO: ?string, UNIDAD: ?string, PC: mixed}  $producto
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function construir(
        TipoMovimiento $tipo,
        array $producto,
        string $cantidad,
        int $dual,
        int $noregContrapartida,
        int $noregProducto,
        string $usuario,
        CarbonInterface $fecha,
        array $config,
    ): array {
        $cantidad = self::decimal($cantidad);
        $costo = self::decimal((string) ($producto['PC'] ?? '0'));
        $monto = bcmul($cantidad, $costo, 6);

        $unidad = trim((string) ($producto['UNIDAD'] ?? ''));
        $codigo = trim((string) ($producto['PRODUCTO'] ?? '')) ?: $producto['LINK'];
        $texto = self::texto($cantidad);
        $sufijo = trim("{$unidad} {$codigo}").';';

        // Signo del stock: salida resta, sobrante suma. La contrapartida lleva el signo opuesto.
        $signo = $tipo->signoStock();
        $cantidadProducto = $signo > 0 ? $cantidad : bcmul($cantidad, '-1', 6);
        $montoProducto = $signo > 0 ? $monto : bcmul($monto, '-1', 6);

        $detalleContrapartida = "{$tipo->prefijo()}  {$texto} {$sufijo}";
        // El sistema actual escribe la cantidad de "Stock Sobrantes" con signo y dos decimales: "-5.00".
        $detalleProducto = $tipo === TipoMovimiento::Salida
            ? "Stock Salidas  {$texto} {$sufijo}"
            : 'Stock Sobrantes  '.number_format(-(float) $cantidad, 2, '.', '')." {$sufijo}";

        // FECHADETALLE y UNIDADPRODUCTO son columnas COMPUTED BY en REGISTRO: las calcula la base.
        $comunes = [
            'FECHA' => $fecha->toDateString(),
            'UNIDAD' => self::corto($unidad, 18),
            'PRODUCTO' => self::corto($producto['PRODUCTO'] ?? null, 18),
            'CALCULO' => 0,
            'CANCELADO' => 0,
            'TURNO' => $config['turno'],
            'TIPO_SESION' => $config['tipo_sesion'],
            'TIPOOPERACION' => $config['tipo_operacion'],
            'NICK' => self::corto($usuario, 32),
            'CODIGO_VENDEDOR' => self::corto($usuario, 36),
            'DUAL' => $dual,
            'PC' => $costo,
            'PV' => $costo,
        ];

        $contrapartida = $comunes + [
            'NOREG' => $noregContrapartida,
            'DETALLE' => self::corto($detalleContrapartida, 250),
            'ULINK' => $config['cuenta_contrapartida'],
            'CANTIDAD' => bcmul($cantidadProducto, '-1', 6),
            'MONTO' => bcmul($montoProducto, '-1', 6),
        ];

        $lineaProducto = $comunes + [
            'NOREG' => $noregProducto,
            'DETALLE' => self::corto($detalleProducto, 250),
            'ULINK' => $producto['LINK'],
            'CANTIDAD' => $cantidadProducto,
            'MONTO' => $montoProducto,
        ];

        return [$contrapartida, $lineaProducto];
    }

    /** Normaliza a texto decimal con 6 decimales (NUMERIC(18,6)). */
    public static function decimal(string $valor): string
    {
        $valor = trim($valor);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $valor)) {
            $valor = '0';
        }

        return bcadd($valor, '0', 6);
    }

    /** Cantidad sin ceros sobrantes, como la escribe el sistema actual: 5, 2.5. */
    public static function texto(string $cantidad): string
    {
        $texto = rtrim(rtrim(self::decimal($cantidad), '0'), '.');

        return $texto === '' || $texto === '-' ? '0' : $texto;
    }

    private static function corto(?string $texto, int $largo): ?string
    {
        return $texto === null ? null : mb_substr($texto, 0, $largo);
    }
}
