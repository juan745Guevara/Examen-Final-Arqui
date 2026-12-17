<?php

namespace Tests\Unit;

use App\Services\Almacen\LineasTraslado;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Requisitos c y d: las tres líneas de un traslado deben ser iguales a las del legacy (docs/legacy/traslados.xlsx).
 * Clase pura: sin base de datos.
 */
class LineasTrasladoTest extends TestCase
{
    use ComparaConExcel;

    private const CONFIG = ['tipo_sesion' => 30, 'igv' => '0.18'];

    /** Productos del Excel (valores reales de CUENTAS en STORE.FDB). */
    private const ORIGEN = ['LINK' => '2080100000053', 'DETALLE' => 'Ajinomen Gallina 50g', 'UNIDAD' => 'NIU', 'PC' => '3.400000', 'PU' => '4.500000'];

    private const DESTINO = ['LINK' => '2080100000054', 'DETALLE' => 'Ajinomen Gallina Picante 50g', 'UNIDAD' => 'NIU', 'PC' => '3.400000', 'PU' => '4.500000'];

    /**
     * Las celdas vacías del Excel no distinguen '' de NULL, así que no se incluyen aquí;
     * PRODUCTO sí se prueba aparte, porque la columna calculada UNIDADPRODUCTO lo delata.
     */
    private const COMUNES = [
        'FECHA' => '2026-12-16', 'CANCELADO' => 0, 'RESTO' => 0, 'TURNO' => 0, 'TIPO_SESION' => 30,
        'NICK' => 'SYSDBA', 'CODIGO_VENDEDOR' => '', 'RESPONSABLE' => '', 'DUAL' => 642955, 'NUMOP' => '',
        'PC' => '3.4', 'PV' => '3.4', 'PU' => '4.5', 'PU_OR' => '4.5', 'ITEM' => 0, 'ESPRODUCTO' => 1,
    ];

    /** Filas de traslados.xlsx: 2 NIU de 2080100000053 a 2080100000054. */
    private static function excel(): array
    {
        return [
            self::COMUNES + [
                'NOREG' => 642955, 'DETALLE' => 'TRASLADO A Ajinomen Gallina Picante 50g', 'UNIDAD' => 'NIU',
                'ULINK' => '2080100000053', 'CANTIDAD' => '-2', 'MONTO' => '-6.8', 'SUBTOTAL' => '-6.8', 'IGV' => '0.18',
            ],
            self::COMUNES + [
                'NOREG' => 642956, 'DETALLE' => 'TRASLADO DE Ajinomen Gallina 50g', 'UNIDAD' => 'NIU',
                'ULINK' => '2080100000054', 'CANTIDAD' => '2', 'MONTO' => '6.8', 'SUBTOTAL' => '6.8', 'IGV' => '0.18',
            ],
            self::COMUNES + [
                'NOREG' => 642957, 'DETALLE' => 'Dif. por traslado de productos 2080100000053 a 2080100000054', 'UNIDAD' => '',
                'ULINK' => '2080100000054', 'MONTO' => '0', 'SUBTOTAL' => '0',
            ],
        ];
    }

    private function lineas(array $origen = self::ORIGEN, array $destino = self::DESTINO, string $cantOrigen = '2', string $cantDestino = '2', string $usuario = 'SYSDBA'): array
    {
        return LineasTraslado::construir(
            $origen, $destino, $cantOrigen, $cantDestino,
            noregOrigen: 642955, noregDestino: 642956, noregDiferencia: 642957,
            usuario: $usuario, fecha: Carbon::parse('2026-12-16'), config: self::CONFIG,
        );
    }

    public function test_el_traslado_es_igual_a_traslados_xlsx(): void
    {
        $lineas = $this->lineas();
        $excel = self::excel();

        $this->assertCount(3, $lineas);
        foreach ([0, 1, 2] as $i) {
            $this->assertLineaIgual($excel[$i], $lineas[$i]);
        }
    }

    public function test_producto_es_null_como_en_el_legacy(): void
    {
        // UNIDADPRODUCTO = UNIDAD||' '||PRODUCTO||'x'||PV (COMPUTED BY). En traslados.xlsx sale vacía,
        // y eso solo pasa si PRODUCTO es NULL. Con PRODUCTO = '' Firebird calcula 'NIU x3.4000'.
        // En STORE.FDB ninguna de las 37 548 líneas de almacén tiene PRODUCTO = ''.
        foreach ($this->lineas() as $i => $linea) {
            $this->assertArrayHasKey('PRODUCTO', $linea);
            $this->assertNull($linea['PRODUCTO'], 'Línea '.($i + 1).': PRODUCTO debe ser NULL, no \'\'.');
        }
    }

    public function test_la_linea_de_diferencia_no_tiene_cantidad_ni_igv(): void
    {
        [, , $diferencia] = $this->lineas();

        $this->assertArrayHasKey('CANTIDAD', $diferencia);
        $this->assertNull($diferencia['CANTIDAD'], 'CANTIDAD NULL para no alterar el stock del destino.');
        $this->assertNull($diferencia['IGV']);
        $this->assertSame('', $diferencia['UNIDAD']);
    }

    public function test_el_dual_es_el_noreg_de_la_primera_linea(): void
    {
        $lineas = $this->lineas();

        $this->assertSame([642955, 642955, 642955], array_column($lineas, 'DUAL'));
        $this->assertSame([642955, 642956, 642957], array_column($lineas, 'NOREG'));
    }

    public function test_no_inserta_columnas_computed_by(): void
    {
        foreach ($this->lineas() as $linea) {
            $this->assertArrayNotHasKey('FECHADETALLE', $linea);
            $this->assertArrayNotHasKey('UNIDADPRODUCTO', $linea);
        }
    }

    public function test_con_costos_distintos_la_diferencia_cuadra_el_asiento(): void
    {
        $destino = ['PC' => '5.000000'] + self::DESTINO;

        [$origen, $destinoLinea, $diferencia] = $this->lineas(destino: $destino, cantOrigen: '2', cantDestino: '3');

        $this->assertNumero('-6.8', $origen['MONTO']);      // 2 × 3.4
        $this->assertNumero('15', $destinoLinea['MONTO']);  // 3 × 5
        $this->assertNumero('-8.2', $diferencia['MONTO']);  // −(−6.8 + 15)
        $this->assertNumero('-8.2', $diferencia['SUBTOTAL']);
        $this->assertNumero('5', $diferencia['PC'], 'La diferencia usa los valores del destino.');
    }

    public function test_el_asiento_siempre_suma_cero(): void
    {
        $casos = [['2', '2', '3.4'], ['1', '5', '0.75'], ['0.5', '0.25', '12.3456'], ['999999', '1', '0']];

        foreach ($casos as [$cantOrigen, $cantDestino, $costoDestino]) {
            $lineas = $this->lineas(destino: ['PC' => $costoDestino] + self::DESTINO, cantOrigen: $cantOrigen, cantDestino: $cantDestino);
            $suma = array_reduce($lineas, fn ($s, $l) => bcadd($s, $l['MONTO'], 6), '0');

            $this->assertNumero('0', $suma, "Traslado $cantOrigen → $cantDestino a costo $costoDestino");
            $this->assertSame($lineas[0]['MONTO'], $lineas[0]['SUBTOTAL']);
            $this->assertSame($lineas[1]['MONTO'], $lineas[1]['SUBTOTAL']);
        }
    }

    public function test_cada_linea_mueve_su_propio_stock(): void
    {
        [$origen, $destino] = $this->lineas(cantOrigen: '6', cantDestino: '1');

        $this->assertNumero('-6', $origen['CANTIDAD']);
        $this->assertNumero('1', $destino['CANTIDAD']);
    }

    public function test_detalle_largo_se_corta_a_64_caracteres(): void
    {
        $destino = ['DETALLE' => str_repeat('Producto con nombre muy largo ', 5)] + self::DESTINO;

        [$origen] = $this->lineas(destino: $destino);

        $this->assertSame(64, mb_strlen($origen['DETALLE']));
        $this->assertStringStartsWith('TRASLADO A Producto con nombre', $origen['DETALLE']);
    }

    public function test_el_detalle_y_el_link_se_limpian_de_espacios(): void
    {
        $origen = ['LINK' => '2080100000053   ', 'DETALLE' => '  Ajinomen Gallina 50g  '] + self::ORIGEN;

        [$lineaOrigen, $lineaDestino, $diferencia] = $this->lineas(origen: $origen);

        $this->assertSame('2080100000053', $lineaOrigen['ULINK']);
        $this->assertSame('TRASLADO DE Ajinomen Gallina 50g', $lineaDestino['DETALLE']);
        $this->assertSame('Dif. por traslado de productos 2080100000053 a 2080100000054', $diferencia['DETALLE']);
    }

    public function test_el_usuario_se_corta_al_largo_de_nick(): void
    {
        [$origen] = $this->lineas(usuario: str_repeat('U', 40));

        $this->assertSame(32, mb_strlen($origen['NICK']));
    }
}
