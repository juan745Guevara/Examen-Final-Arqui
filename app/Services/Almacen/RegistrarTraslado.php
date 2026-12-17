<?php

namespace App\Services\Almacen;

use App\Models\Cuenta;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Traslada producto entre dos cuentas (almacenes) con el mismo asiento que el sistema legacy.
 *
 * Graba en REGISTRO (TIPO_SESION = 30) tres líneas que suman cero (ver docs/legacy/traslados.xlsx):
 *   1) cuenta origen  : "TRASLADO A <detalle destino>"  CANTIDAD -n  MONTO -n*PC
 *   2) cuenta destino : "TRASLADO DE <detalle origen>"  CANTIDAD +m  MONTO +m*PC
 *   3) cuenta destino : "Dif. por traslado de productos <origen> a <destino>"  CANTIDAD NULL  MONTO -(1+2)
 * NOREG sale de GENNROREG por línea y DUAL es el NOREG de la línea 1.
 * CUENTAS.CANTIDAD lo recalculan los triggers RECALCULO_*: aquí nunca se actualiza.
 */
class RegistrarTraslado
{
    /** Largo máximo del DETALLE, igual que el sistema legacy. */
    public const LARGO_DETALLE = 64;

    public const TIPO_SESION = 30;

    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @return array{dual: int, noregs: list<int>, origen: array<string, string>, destino: array<string, string>, montos: list<string>}
     *
     * @throws ValidationException
     */
    public function ejecutar(
        string $linkOrigen,
        string $linkDestino,
        string $cantidadOrigen,
        string $cantidadDestino,
        CarbonInterface|string $fecha,
        string $usuario,
    ): array {
        $linkOrigen = trim($linkOrigen);
        $linkDestino = trim($linkDestino);
        $cantidadOrigen = LineasMovimiento::decimal($cantidadOrigen);
        $cantidadDestino = LineasMovimiento::decimal($cantidadDestino);
        $fecha = $fecha instanceof CarbonInterface ? $fecha : Carbon::parse($fecha);
        $generador = config('inventario.generador');

        if ($linkOrigen === $linkDestino) {
            throw ValidationException::withMessages([
                'cuenta_destino' => 'La cuenta de origen y la de destino deben ser distintas.',
            ]);
        }

        foreach (['cantidad_origen' => $cantidadOrigen, 'cantidad_destino' => $cantidadDestino] as $campo => $valor) {
            if (bccomp($valor, '0', 6) <= 0) {
                throw ValidationException::withMessages([$campo => 'La cantidad debe ser mayor que cero.']);
            }
        }

        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $linkOrigen, $linkDestino, $cantidadOrigen, $cantidadDestino, $fecha, $usuario, $generador) {
            // Lee y bloquea ambas cuentas; el stock se valida con el valor vigente en este momento.
            $origen = $this->bloquear($conexion, $linkOrigen, 'cuenta_origen', 'origen');
            $destino = $this->bloquear($conexion, $linkDestino, 'cuenta_destino', 'destino');

            $stock = LineasMovimiento::decimal((string) $origen['CANTIDAD']);
            if (bccomp($stock, $cantidadOrigen, 6) < 0) {
                throw ValidationException::withMessages([
                    'cantidad_origen' => 'Stock insuficiente en el origen: hay '.LineasMovimiento::texto($stock).' y se pide '.LineasMovimiento::texto($cantidadOrigen).'.',
                ]);
            }

            $noreg1 = $this->siguienteNoreg($conexion, $generador);
            $noreg2 = $this->siguienteNoreg($conexion, $generador);
            $noreg3 = $this->siguienteNoreg($conexion, $generador);

            $lineas = self::construir($origen, $destino, $cantidadOrigen, $cantidadDestino, [$noreg1, $noreg2, $noreg3], $usuario, $fecha);

            // Regla contable: el asiento debe sumar cero para no descuadrar el balance.
            $suma = '0';
            foreach ($lineas as $linea) {
                $suma = bcadd($suma, $linea['MONTO'], 6);
            }
            if (bccomp($suma, '0', 6) !== 0) {
                throw new LogicException('El traslado no cuadra: la suma de MONTO no es cero.');
            }

            foreach ($lineas as $linea) {
                $conexion->table('REGISTRO')->insert($linea);
            }

            // Los triggers RECALCULO_R_INSERTAR ya actualizaron CUENTAS.CANTIDAD.
            return [
                'dual' => $noreg1,
                'noregs' => [$noreg1, $noreg2, $noreg3],
                'origen' => [
                    'link' => $linkOrigen,
                    'detalle' => (string) $origen['DETALLE'],
                    'stock_anterior' => $stock,
                    'stock_nuevo' => LineasMovimiento::decimal((string) $conexion->table('CUENTAS')->where('LINK', $linkOrigen)->value('CANTIDAD')),
                ],
                'destino' => [
                    'link' => $linkDestino,
                    'detalle' => (string) $destino['DETALLE'],
                    'stock_anterior' => LineasMovimiento::decimal((string) $destino['CANTIDAD']),
                    'stock_nuevo' => LineasMovimiento::decimal((string) $conexion->table('CUENTAS')->where('LINK', $linkDestino)->value('CANTIDAD')),
                ],
                'montos' => array_column($lineas, 'MONTO'),
            ];
        });
    }

    /**
     * Arma las 3 líneas de REGISTRO. Función pura (sin base de datos) para poder probarla de forma unitaria.
     *
     * @param  array<string, mixed>  $origen   fila de CUENTAS (LINK, DETALLE, UNIDAD, PC, PU)
     * @param  array<string, mixed>  $destino  fila de CUENTAS
     * @param  array{0: int, 1: int, 2: int}  $noregs
     * @return list<array<string, mixed>>
     */
    public static function construir(
        array $origen,
        array $destino,
        string $cantidadOrigen,
        string $cantidadDestino,
        array $noregs,
        string $usuario,
        CarbonInterface $fecha,
    ): array {
        $cantidadOrigen = LineasMovimiento::decimal($cantidadOrigen);
        $cantidadDestino = LineasMovimiento::decimal($cantidadDestino);

        $linkOrigen = trim((string) $origen['LINK']);
        $linkDestino = trim((string) $destino['LINK']);
        $detalleOrigen = trim((string) $origen['DETALLE']);
        $detalleDestino = trim((string) $destino['DETALLE']);

        // Cada línea de producto valora la cantidad con el costo (PC) de su propia cuenta.
        $pcOrigen = LineasMovimiento::decimal((string) $origen['PC']);
        $pcDestino = LineasMovimiento::decimal((string) $destino['PC']);
        $monto1 = bcmul(bcmul($cantidadOrigen, '-1', 6), $pcOrigen, 6);
        $monto2 = bcmul($cantidadDestino, $pcDestino, 6);
        // Diferencia de valor entre lo que sale y lo que entra, para que el asiento sume cero.
        $monto3 = bcmul(bcadd($monto1, $monto2, 6), '-1', 6);

        // FECHADETALLE y UNIDADPRODUCTO son columnas COMPUTED BY en REGISTRO: las calcula la base.
        $comunes = [
            'FECHA' => $fecha->toDateString(),
            'PRODUCTO' => '',
            'CANCELADO' => 0,
            'RESTO' => 0,
            'TURNO' => 0,
            'TIPO_SESION' => self::TIPO_SESION,
            'NICK' => mb_substr($usuario, 0, 32),
            'CODIGO_VENDEDOR' => '',
            'RESPONSABLE' => '',
            'NUMOP' => '',
            'DUAL' => $noregs[0],
            'ITEM' => 0,
            'ESPRODUCTO' => 1,
        ];

        // PC = PV = costo (CUENTAS.PC); PU = PU_OR = precio unitario de venta (CUENTAS.PU, 4.5 en traslados.xlsx).
        $precios = static fn (array $c): array => [
            'PC' => LineasMovimiento::decimal((string) $c['PC']),
            'PV' => LineasMovimiento::decimal((string) $c['PC']),
            'PU' => LineasMovimiento::decimal((string) $c['PU']),
            'PU_OR' => LineasMovimiento::decimal((string) $c['PU']),
        ];

        $linea1 = $comunes + $precios($origen) + [
            'NOREG' => $noregs[0],
            'DETALLE' => self::detalle("TRASLADO A {$detalleDestino}"),
            'UNIDAD' => trim((string) ($origen['UNIDAD'] ?? '')),
            'ULINK' => $linkOrigen,
            'CANTIDAD' => bcmul($cantidadOrigen, '-1', 6),
            'MONTO' => $monto1,
            'SUBTOTAL' => $monto1,
            'IGV' => '0.18',
        ];

        $linea2 = $comunes + $precios($destino) + [
            'NOREG' => $noregs[1],
            'DETALLE' => self::detalle("TRASLADO DE {$detalleOrigen}"),
            'UNIDAD' => trim((string) ($destino['UNIDAD'] ?? '')),
            'ULINK' => $linkDestino,
            'CANTIDAD' => $cantidadDestino,
            'MONTO' => $monto2,
            'SUBTOTAL' => $monto2,
            'IGV' => '0.18',
        ];

        $linea3 = $comunes + $precios($destino) + [
            'NOREG' => $noregs[2],
            'DETALLE' => self::detalle("Dif. por traslado de productos {$linkOrigen} a {$linkDestino}"),
            'UNIDAD' => '',
            'ULINK' => $linkDestino,
            'CANTIDAD' => null,
            'MONTO' => $monto3,
            'SUBTOTAL' => $monto3,
            'IGV' => null,
        ];

        return [$linea1, $linea2, $linea3];
    }

    /** DETALLE cortado al máximo del legacy (64 caracteres). */
    public static function detalle(string $texto): string
    {
        return mb_substr($texto, 0, self::LARGO_DETALLE);
    }

    /**
     * Lee y bloquea una cuenta de producto.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function bloquear(ConnectionInterface $conexion, string $link, string $campo, string $rol): array
    {
        $fila = $conexion->selectOne(
            'SELECT NOREG, LINK, ULINK, DETALLE, UNIDAD, PC, PV, PU, CANTIDAD, ESPRODUCTO FROM CUENTAS WHERE LINK = ? WITH LOCK',
            [$link]
        );

        if (! $fila || (int) $fila->ESPRODUCTO !== Cuenta::TIPO_PRODUCTO) {
            throw ValidationException::withMessages([
                $campo => "La cuenta de {$rol} no existe o no es un producto.",
            ]);
        }

        return (array) $fila;
    }

    private function siguienteNoreg(ConnectionInterface $conexion, string $generador): int
    {
        if (! preg_match('/^[A-Z0-9_$]+$/', $generador)) {
            throw new \InvalidArgumentException('Nombre de generador inválido.');
        }

        return (int) $conexion->selectOne("SELECT GEN_ID($generador, 1) AS ID FROM RDB\$DATABASE")->ID;
    }
}
