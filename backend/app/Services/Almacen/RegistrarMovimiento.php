<?php

namespace App\Services\Almacen;

use App\Enums\TipoMovimiento;
use App\Models\Cuenta;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Graba un ajuste de almacén (salida o sobrante) en REGISTRO.
 *
 * Es el único punto de la aplicación que escribe en la base. Todo ocurre en una transacción:
 * si un producto falla, no se graba nada.
 */
class RegistrarMovimiento
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @param  array<int, array{producto: int|string, cantidad: string|int|float}>  $items  producto = CUENTAS.NOREG
     * @return int DUAL de la operación (agrupa todas sus líneas)
     *
     * @throws ValidationException si un producto no existe, no es producto o no tiene stock suficiente
     */
    public function ejecutar(TipoMovimiento $tipo, array $items, string $usuario, ?CarbonInterface $fecha = null): int
    {
        $config = config('inventario');
        $fecha ??= Carbon::today();
        $usuario = mb_strtoupper(trim($usuario));
        $items = $this->agrupar($items);

        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $tipo, $items, $usuario, $fecha, $config) {
            $this->verificarContrapartida($conexion, $config['cuenta_contrapartida']);

            $dual = $this->siguienteNumero($conexion, $config['generador']);

            foreach ($items as $indice => [$noreg, $cantidad]) {
                $producto = $this->bloquearProducto($conexion, $noreg, $indice);

                if ($tipo === TipoMovimiento::Salida && ! $config['permitir_stock_negativo']
                    && bccomp($cantidad, LineasMovimiento::decimal((string) $producto['CANTIDAD']), 6) > 0) {
                    throw ValidationException::withMessages([
                        "items.$indice.cantidad" => sprintf(
                            'Stock insuficiente de %s: hay %s y se quiere retirar %s.',
                            trim((string) $producto['DETALLE']),
                            LineasMovimiento::texto((string) $producto['CANTIDAD']),
                            LineasMovimiento::texto($cantidad),
                        ),
                    ]);
                }

                $lineas = LineasMovimiento::construir(
                    $tipo, $producto, $cantidad, $dual,
                    $this->siguienteNumero($conexion, $config['generador']),
                    $this->siguienteNumero($conexion, $config['generador']),
                    $usuario, $fecha, $config,
                );

                // Los triggers RECALCULO_R_INSERTAR actualizan CUENTAS.CANTIDAD y MONTO.
                $conexion->table('REGISTRO')->insert($lineas[0]);
                $conexion->table('REGISTRO')->insert($lineas[1]);
            }

            return $dual;
        });
    }

    /**
     * Suma las cantidades de un mismo producto repetido y normaliza a decimal.
     *
     * @return array<int, array{0: int, 1: string}> indexado como el formulario, para ubicar los errores
     */
    private function agrupar(array $items): array
    {
        $agrupados = [];
        $indicePorProducto = [];

        foreach ($items as $indice => $item) {
            $noreg = (int) $item['producto'];
            $cantidad = LineasMovimiento::decimal((string) $item['cantidad']);

            if (isset($indicePorProducto[$noreg])) {
                $primero = $indicePorProducto[$noreg];
                $agrupados[$primero][1] = bcadd($agrupados[$primero][1], $cantidad, 6);
            } else {
                $indicePorProducto[$noreg] = $indice;
                $agrupados[$indice] = [$noreg, $cantidad];
            }
        }

        return $agrupados;
    }

    /** Lee y bloquea la fila del producto hasta el fin de la transacción. */
    private function bloquearProducto(ConnectionInterface $conexion, int $noreg, int $indice): array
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

    private function verificarContrapartida(ConnectionInterface $conexion, string $link): void
    {
        if ($conexion->table('CUENTAS')->where('LINK', $link)->value('NOREG') === null) {
            throw new \RuntimeException("No existe la cuenta contrapartida $link en CUENTAS.");
        }
    }

    private function siguienteNumero(ConnectionInterface $conexion, string $generador): int
    {
        if (! preg_match('/^[A-Z0-9_$]+$/', $generador)) {
            throw new \InvalidArgumentException('Nombre de generador inválido.');
        }

        return (int) $conexion->selectOne("SELECT GEN_ID($generador, 1) AS ID FROM RDB\$DATABASE")->ID;
    }
}
