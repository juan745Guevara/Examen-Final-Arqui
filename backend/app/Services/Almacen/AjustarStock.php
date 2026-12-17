<?php

namespace App\Services\Almacen;

use App\Enums\TipoMovimiento;
use App\Models\Cuenta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

/**
 * Ajusta el stock de un producto al valor contado físicamente.
 *
 * Graba en REGISTRO (TIPO_SESION = 3) dos líneas que suman cero:
 *   1) contrapartida en la cuenta 3707 "Sobrante y faltante"
 *   2) el producto (hijo de la cuenta de stock 20801)
 * NOREG sale de GENNROREG y DUAL es el NOREG de la primera línea.
 * Diferencia positiva = "Sobrantes"; negativa = "Salidas" (formato del sistema actual).
 */
class AjustarStock
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @return array{dual: int, noregs: list<int>, tipo: string, diferencia: string, stock_anterior: string, stock_nuevo: string}
     *
     * @throws ValidationException
     */
    public function ejecutar(int $noregProducto, string $stockContado, string $usuario): array
    {
        $config = config('inventario');
        $ajuste = $config['ajuste'];
        $lineasConfig = ['cuenta_contrapartida' => $ajuste['cuenta_contrapartida']] + $config;

        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $noregProducto, $stockContado, $usuario, $ajuste, $lineasConfig, $config) {
            if ($conexion->table('CUENTAS')->where('LINK', $ajuste['cuenta_contrapartida'])->value('NOREG') === null) {
                throw new RuntimeException("No existe la cuenta contrapartida {$ajuste['cuenta_contrapartida']} en CUENTAS.");
            }

            // Lee y bloquea el producto: la diferencia se calcula con el stock vigente en este momento.
            $producto = $conexion->selectOne(
                'SELECT NOREG, LINK, ULINK, DETALLE, PRODUCTO, UNIDAD, PC, CANTIDAD, ESPRODUCTO FROM CUENTAS WHERE NOREG = ? WITH LOCK',
                [$noregProducto]
            );

            if (! $producto || (int) $producto->ESPRODUCTO !== Cuenta::TIPO_PRODUCTO || trim((string) $producto->ULINK) !== $ajuste['cuenta_stock']) {
                throw ValidationException::withMessages([
                    'producto' => "El producto no existe o no pertenece a la cuenta de stock {$ajuste['cuenta_stock']}.",
                ]);
            }

            $anterior = LineasMovimiento::decimal((string) $producto->CANTIDAD);
            [$tipo, $cantidad, $diferencia] = self::calcular($anterior, $stockContado);

            if ($tipo === null) {
                throw ValidationException::withMessages([
                    'stock' => 'El stock ya es '.LineasMovimiento::texto($anterior).': no hay nada que ajustar.',
                ]);
            }

            $primero = $this->siguienteNoreg($conexion, $config['generador']);
            $segundo = $this->siguienteNoreg($conexion, $config['generador']);

            $lineas = LineasMovimiento::construir(
                $tipo, (array) $producto, $cantidad,
                dual: $primero,
                noregContrapartida: $primero,
                noregProducto: $segundo,
                usuario: $usuario,
                fecha: Carbon::today(),
                config: $lineasConfig,
            );

            // Regla contable: las dos líneas deben sumar cero para no descuadrar el balance.
            if (bccomp(bcadd($lineas[0]['MONTO'], $lineas[1]['MONTO'], 6), '0', 6) !== 0) {
                throw new LogicException('El ajuste no cuadra: la suma de MONTO no es cero.');
            }

            $conexion->table('REGISTRO')->insert($lineas[0]);
            $conexion->table('REGISTRO')->insert($lineas[1]);

            // Los triggers RECALCULO_R_INSERTAR ya actualizaron CUENTAS.CANTIDAD.
            $nuevo = LineasMovimiento::decimal((string) $conexion->table('CUENTAS')->where('NOREG', $noregProducto)->value('CANTIDAD'));

            return [
                'dual' => $primero,
                'noregs' => [$primero, $segundo],
                'tipo' => $tipo->value,
                'diferencia' => $diferencia,
                'stock_anterior' => $anterior,
                'stock_nuevo' => $nuevo,
            ];
        });
    }

    /**
     * Diferencia entre el stock contado y el actual.
     *
     * @return array{0: ?TipoMovimiento, 1: string, 2: string} [tipo, cantidad positiva, diferencia con signo]
     */
    public static function calcular(string $actual, string $contado): array
    {
        $diferencia = bcsub(LineasMovimiento::decimal($contado), LineasMovimiento::decimal($actual), 6);
        $signo = bccomp($diferencia, '0', 6);

        return match ($signo) {
            0 => [null, '0.000000', $diferencia],
            1 => [TipoMovimiento::Sobrante, $diferencia, $diferencia],
            -1 => [TipoMovimiento::Salida, bcmul($diferencia, '-1', 6), $diferencia],
        };
    }

    private function siguienteNoreg(ConnectionInterface $conexion, string $generador): int
    {
        if (! preg_match('/^[A-Z0-9_$]+$/', $generador)) {
            throw new \InvalidArgumentException('Nombre de generador inválido.');
        }

        return (int) $conexion->selectOne("SELECT GEN_ID($generador, 1) AS ID FROM RDB\$DATABASE")->ID;
    }
}
