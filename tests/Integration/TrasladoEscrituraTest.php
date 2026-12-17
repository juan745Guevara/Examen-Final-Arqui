<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Requisitos c y d: POST /traslados graba en la copia de pruebas registros iguales a docs/legacy/traslados.xlsx.
 * Todo se revierte al terminar cada prueba.
 */
class TrasladoEscrituraTest extends EscrituraTestCase
{
    /** Productos del Excel: Ajinomen Gallina 50g → Ajinomen Gallina Picante 50g. */
    private const ORIGEN = '2080100000053';

    private const DESTINO = '2080100000054';

    /** Columnas que cambian en cada operación; el resto debe ser idéntico al Excel. */
    private const VARIABLES = ['NOREG', 'DUAL', 'FECHA', 'FECHADETALLE', 'NICK'];

    private function trasladar(int $origen, int $destino, $cantOrigen, $cantDestino)
    {
        return $this->postJson('/traslados', [
            'origen' => $origen,
            'destino' => $destino,
            'cantidad_origen' => $cantOrigen,
            'cantidad_destino' => $cantDestino,
        ]);
    }

    public function test_el_traslado_grabado_es_igual_a_traslados_xlsx(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $destino = $this->cuenta(self::DESTINO);

        if ((float) $origen->CANTIDAD < 2) {
            $this->markTestSkipped('El producto origen del Excel no tiene 2 unidades en la copia.');
        }

        $dual = $this->trasladar($origen->NOREG, $destino->NOREG, 2, 2)->assertCreated()->json('dual');

        $lineas = $this->lineas($dual);
        $excel = ExcelLegacy::filas('traslados.xlsx');

        $this->assertCount(3, $lineas);
        foreach ([0, 1, 2] as $i) {
            $this->assertFilaIgualAlExcel($excel[$i], $lineas[$i], self::VARIABLES, 'Línea '.($i + 1));
        }
        $this->assertNull($lineas[2]['CANTIDAD'], 'La línea de diferencia no mueve stock.');
    }

    public function test_dual_es_el_noreg_de_la_primera_linea_y_nick_el_usuario(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $destino = $this->cuenta(self::DESTINO);

        $respuesta = $this->trasladar($origen->NOREG, $destino->NOREG, 1, 1)->assertCreated();
        $lineas = $this->lineas($respuesta->json('dual'));

        $this->assertSame($lineas[0]['NOREG'], $respuesta->json('dual'));
        $this->assertSame(array_column($lineas, 'NOREG'), $respuesta->json('noregs'));
        foreach ($lineas as $linea) {
            $this->assertSame(self::USUARIO_PRUEBAS, trim($linea['NICK']));
            $this->assertSame(30, (int) $linea['TIPO_SESION']);
            $this->assertSame(now()->toDateString(), substr((string) $linea['FECHA'], 0, 10));
        }
    }

    public function test_mueve_el_stock_de_origen_y_destino(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $destino = $this->cuenta(self::DESTINO);
        $antes = [$this->stock(self::ORIGEN), $this->stock(self::DESTINO)];

        $this->trasladar($origen->NOREG, $destino->NOREG, 1, 3)->assertCreated();

        $this->assertSame(bcsub($antes[0], '1', 6), $this->stock(self::ORIGEN));
        $this->assertSame(bcadd($antes[1], '3', 6), $this->stock(self::DESTINO));
    }

    public function test_con_costos_distintos_la_diferencia_cuadra_el_asiento(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $destino = DB::connection('firebird')->table('CUENTAS')
            ->where('ULINK', '20801')->where('ESPRODUCTO', 1)
            ->where('PC', '>', 0)->where('PC', '<>', $origen->PC)
            ->orderBy('NOREG')->first();
        $this->assertNotNull($destino, 'No hay un producto con otro costo.');

        $respuesta = $this->trasladar($origen->NOREG, $destino->NOREG, 1, 1)->assertCreated();
        $dual = $respuesta->json('dual');
        $lineas = $this->lineas($dual);

        $esperada = bcsub((string) $origen->PC, (string) $destino->PC, 6);
        $this->assertSame(0, bccomp($esperada, (string) $lineas[2]['MONTO'], 6), 'Diferencia = costo origen − costo destino.');
        $this->assertSame(0, bccomp($esperada, (string) $respuesta->json('diferencia'), 6));
        $this->assertSame('0.000000', $this->sumaMonto($dual));
    }

    public function test_sin_stock_en_el_origen_no_graba_nada(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $destino = $this->cuenta(self::DESTINO);
        $antes = [$this->stock(self::ORIGEN), $this->stock(self::DESTINO), $this->filasDe(self::ORIGEN), $this->filasDe(self::DESTINO)];

        $this->trasladar($origen->NOREG, $destino->NOREG, bcadd($antes[0], '1', 0), 1)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cantidad_origen' => 'Stock insuficiente']);

        $this->assertSame($antes, [$this->stock(self::ORIGEN), $this->stock(self::DESTINO), $this->filasDe(self::ORIGEN), $this->filasDe(self::DESTINO)]);
    }

    public function test_rechaza_productos_inexistentes_o_cuentas_que_no_son_producto(): void
    {
        $origen = $this->cuenta(self::ORIGEN);
        $utilidades = $this->cuenta('5932'); // ESPRODUCTO NULL

        $this->trasladar($origen->NOREG, 999999999, 1, 1)->assertJsonValidationErrors('destino');
        $this->trasladar(999999999, $origen->NOREG, 1, 1)->assertJsonValidationErrors('origen');
        $this->trasladar($origen->NOREG, $utilidades->NOREG, 1, 1)->assertJsonValidationErrors('destino');
        $this->assertSame(0, DB::connection('firebird')->table('REGISTRO')->where('NICK', self::USUARIO_PRUEBAS)->where('TIPO_SESION', 30)->count());
    }
}
