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
 * Registra un traslado de un producto a otro (mismo u otro almacén) con el formato del legacy
 * (requisito c, docs/legacy/traslados.xlsx).
 *
 * En UNA transacción:
 *   1) Bloquea origen y destino (SELECT ... WITH LOCK) y valida origen ≠ destino y stock del origen.
 *   2) Pide tres NOREG a GENNROREG; DUAL = NOREG de la línea 1.
 *   3) Inserta las tres líneas de LineasTraslado y verifica que la suma de MONTO del DUAL sea cero.
 * Si algo falla no se graba nada. CUENTAS.CANTIDAD y MONTO los actualizan los triggers RECALCULO_R_*.
 */
class RegistrarTraslado
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @param  int  $origen  CUENTAS.NOREG del producto que sale
     * @param  int  $destino  CUENTAS.NOREG del producto que entra
     * @return array{dual: int, noregs: list<int>, diferencia: string}
     *
     * @throws ValidationException origen = destino, producto inexistente o stock insuficiente
     */
    public function ejecutar(
        int $origen,
        int $destino,
        string|int|float $cantidadOrigen,
        string|int|float $cantidadDestino,
        string $usuario,
        ?CarbonInterface $fecha = null,
    ): array {
        if ($origen === $destino) {
            throw ValidationException::withMessages(['destino' => 'El producto destino debe ser distinto del origen.']);
        }

        $config = config('inventario');
        $fecha ??= Carbon::today();
        $usuario = mb_strtoupper(trim($usuario));
        $cantidadOrigen = LineasMovimiento::decimal((string) $cantidadOrigen);
        $cantidadDestino = LineasMovimiento::decimal((string) $cantidadDestino);
        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $config, $origen, $destino, $cantidadOrigen, $cantidadDestino, $usuario, $fecha) {
            // Se bloquea siempre en el mismo orden (NOREG menor primero) para no provocar deadlocks.
            $productos = [];
            $orden = [$origen => 'origen', $destino => 'destino'];
            ksort($orden);
            foreach ($orden as $noreg => $campo) {
                $productos[$campo] = $this->bloquearProducto($conexion, $noreg, $campo);
            }

            $stock = LineasMovimiento::decimal((string) $productos['origen']['CANTIDAD']);

            if (! $config['permitir_stock_negativo'] && bccomp($cantidadOrigen, $stock, 6) > 0) {
                throw ValidationException::withMessages([
                    'cantidad_origen' => sprintf(
                        'Stock insuficiente de %s: hay %s y se quiere trasladar %s.',
                        trim((string) $productos['origen']['DETALLE']),
                        LineasMovimiento::texto($stock),
                        LineasMovimiento::texto($cantidadOrigen),
                    ),
                ]);
            }

            $lineas = LineasTraslado::construir(
                $productos['origen'],
                $productos['destino'],
                $cantidadOrigen,
                $cantidadDestino,
                noregOrigen: $this->siguienteNoreg($conexion, $config['generador']),
                noregDestino: $this->siguienteNoreg($conexion, $config['generador']),
                noregDiferencia: $this->siguienteNoreg($conexion, $config['generador']),
                usuario: $usuario,
                fecha: $fecha,
                config: $config['traslados'],
            );

            foreach ($lineas as $linea) {
                $conexion->table('REGISTRO')->insert($linea);
            }

            $dual = $lineas[0]['DUAL'];
            $suma = (string) $conexion->table('REGISTRO')->where('DUAL', $dual)->sum('MONTO');

            if (bccomp(LineasMovimiento::decimal($suma), '0', 4) !== 0) {
                throw new LogicException("El traslado no cuadra: la suma de MONTO del DUAL $dual es $suma.");
            }

            return [
                'dual' => $dual,
                'noregs' => array_column($lineas, 'NOREG'),
                'diferencia' => $lineas[2]['MONTO'],
            ];
        });
    }

    /** Lee y bloquea el producto hasta el fin de la transacción. */
    private function bloquearProducto(ConnectionInterface $conexion, int $noreg, string $campo): array
    {
        $fila = $conexion->selectOne(
            'SELECT NOREG, LINK, ULINK, DETALLE, UNIDAD, PC, PU, CANTIDAD, ESPRODUCTO FROM CUENTAS WHERE NOREG = ? WITH LOCK',
            [$noreg]
        );

        if (! $fila || (int) $fila->ESPRODUCTO !== Cuenta::TIPO_PRODUCTO) {
            throw ValidationException::withMessages([
                $campo => "El producto $campo no existe o no es un producto.",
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
