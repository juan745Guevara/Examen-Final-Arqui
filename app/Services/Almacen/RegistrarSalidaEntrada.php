<?php

namespace App\Services\Almacen;

use App\Models\Cuenta;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

/**
 * Registra un documento de entrada o salida de almacén (requisito b del examen)
 * con el mismo formato que el legacy (docs/legacy/salidas.xlsx).
 *
 * En UNA transacción:
 *   1) DUAL = GEN_ID(GENNROREG, 1), pedido antes de las líneas (no es NOREG de ninguna línea).
 *   2) Por cada ítem, dos líneas (contrapartida en la cuenta del tipo y producto), cada una con su NOREG.
 *   3) Se verifica que la suma de MONTO del DUAL sea cero.
 * Si algo falla no se graba nada. CUENTAS.CANTIDAD y MONTO los actualizan los triggers RECALCULO_R_*.
 */
class RegistrarSalidaEntrada
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @param  string  $sentido  LineasSalidaEntrada::SALIDA o ::ENTRADA
     * @param  string  $tipo  clave de config('inventario.movimientos'), p. ej. "merma"
     * @param  array<int, array{producto: int|string, cantidad: string|int|float}>  $items  producto = CUENTAS.NOREG
     * @return array{dual: int, noregs: list<int>, total: string}
     *
     * @throws ValidationException tipo inválido, producto inexistente o stock insuficiente
     */
    public function ejecutar(
        string $sentido,
        string $tipo,
        string $glosa,
        string $documento,
        array $items,
        string $usuario,
        ?CarbonInterface $fecha = null,
    ): array {
        $config = config('inventario');
        $tipoMovimiento = $config['movimientos'][$tipo] ?? null;

        if ($tipoMovimiento === null) {
            throw ValidationException::withMessages(['tipo' => 'El tipo de movimiento no existe.']);
        }

        $fecha ??= Carbon::today();
        $usuario = mb_strtoupper(trim($usuario));
        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $config, $sentido, $tipoMovimiento, $glosa, $documento, $items, $usuario, $fecha) {
            if ($conexion->table('CUENTAS')->where('LINK', $tipoMovimiento['cuenta'])->value('NOREG') === null) {
                throw new RuntimeException("No existe la cuenta {$tipoMovimiento['cuenta']} del tipo {$tipoMovimiento['etiqueta']} en CUENTAS.");
            }

            $dual = $this->siguienteNoreg($conexion, $config['generador']);
            $noregs = [];
            $total = '0';
            $retirado = []; // cantidad acumulada por producto, por si se repite en el documento

            foreach ($items as $indice => $item) {
                $producto = $this->bloquearProducto($conexion, (int) $item['producto'], $indice);
                $cantidad = LineasMovimiento::decimal((string) $item['cantidad']);

                if ($sentido === LineasSalidaEntrada::SALIDA && ! $config['permitir_stock_negativo']) {
                    $noreg = (int) $producto['NOREG'];
                    $retirado[$noreg] = bcadd($retirado[$noreg] ?? '0', $cantidad, 6);
                    $stock = LineasMovimiento::decimal((string) $producto['CANTIDAD']);

                    if (bccomp($retirado[$noreg], $stock, 6) > 0) {
                        throw ValidationException::withMessages([
                            "items.$indice.cantidad" => sprintf(
                                'Stock insuficiente de %s: hay %s y se quiere retirar %s.',
                                trim((string) $producto['DETALLE']),
                                LineasMovimiento::texto($stock),
                                LineasMovimiento::texto($retirado[$noreg]),
                            ),
                        ]);
                    }
                }

                $lineas = LineasSalidaEntrada::construir(
                    $sentido, $tipoMovimiento, $glosa, $documento, $producto, $cantidad,
                    dual: $dual,
                    noregContrapartida: $this->siguienteNoreg($conexion, $config['generador']),
                    noregProducto: $this->siguienteNoreg($conexion, $config['generador']),
                    usuario: $usuario,
                    fecha: $fecha,
                );

                foreach ($lineas as $linea) {
                    $conexion->table('REGISTRO')->insert($linea);
                    $noregs[] = $linea['NOREG'];
                }

                $total = bcadd($total, ltrim($lineas[0]['MONTO'], '-'), 6);
            }

            // Regla contable: el documento no debe descuadrar el balance.
            $suma = (string) $conexion->table('REGISTRO')->where('DUAL', $dual)->sum('MONTO');

            if (bccomp(LineasMovimiento::decimal($suma), '0', 4) !== 0) {
                throw new LogicException("El movimiento no cuadra: la suma de MONTO del DUAL $dual es $suma.");
            }

            return ['dual' => $dual, 'noregs' => $noregs, 'total' => $total];
        });
    }

    /** Lee y bloquea el producto hasta el fin de la transacción. */
    private function bloquearProducto(ConnectionInterface $conexion, int $noreg, int|string $indice): array
    {
        $fila = $conexion->selectOne(
            'SELECT NOREG, LINK, DETALLE, PRODUCTO, UNIDAD, PC, CANTIDAD, ESPRODUCTO FROM CUENTAS WHERE NOREG = ? WITH LOCK',
            [$noreg]
        );

        if (! $fila || (int) $fila->ESPRODUCTO !== Cuenta::TIPO_PRODUCTO) {
            throw ValidationException::withMessages([
                "items.$indice.producto" => 'El producto seleccionado no existe o no es un producto.',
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
