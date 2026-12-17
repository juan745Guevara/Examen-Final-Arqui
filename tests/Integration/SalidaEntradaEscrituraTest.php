<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Requisitos b y d: POST /movimientos graba en la copia de pruebas registros iguales a docs/legacy/salidas.xlsx.
 * Todo se revierte al terminar cada prueba.
 */
class SalidaEntradaEscrituraTest extends EscrituraTestCase
{
    /** Producto del Excel: 2080100000005 "220 Energy 330ml", costo 1.2. */
    private const PRODUCTO_EXCEL = '2080100000005';

    private const CUENTA_MERMA = '593109';

    /** Columnas que cambian en cada operación; el resto debe ser idéntico al Excel. */
    private const VARIABLES = ['NOREG', 'DUAL', 'FECHA', 'FECHADETALLE', 'NICK', 'CODIGO_VENDEDOR'];

    private function registrar(string $sentido, array $items, string $glosa = 'POR CONTEO EN PRODUCTOS', string $documento = '123456')
    {
        return $this->postJson('/movimientos', [
            'sentido' => $sentido,
            'tipo' => 'merma',
            'glosa' => $glosa,
            'documento' => $documento,
            'items' => $items,
        ]);
    }

    /** Un producto del almacén 20801 con stock y costo, distinto de los excluidos. */
    private function productoConStock(float $minimo, array $excluir = []): object
    {
        $producto = DB::connection('firebird')->table('CUENTAS')
            ->where('ULINK', '20801')->where('ESPRODUCTO', 1)
            ->where('CANTIDAD', '>=', $minimo)->where('PC', '>', 0)
            ->whereNotIn('LINK', $excluir ?: [''])
            ->orderBy('NOREG')->first();

        $this->assertNotNull($producto, 'No hay productos con stock en la copia de pruebas.');

        return $producto;
    }

    public function test_la_salida_grabada_es_igual_a_salidas_xlsx(): void
    {
        $producto = $this->cuenta(self::PRODUCTO_EXCEL);
        // En la copia el producto tiene stock 0: primero entran 4 para poder repetir la salida del Excel.
        $this->registrar('entrada', [['producto' => $producto->NOREG, 'cantidad' => 4]])->assertCreated();

        $dual = $this->registrar('salida', [['producto' => $producto->NOREG, 'cantidad' => 4]])
            ->assertCreated()
            ->json('dual');

        $lineas = $this->lineas($dual);
        $excel = ExcelLegacy::filas('salidas.xlsx');

        $this->assertCount(2, $lineas);
        $this->assertFilaIgualAlExcel($excel[0], $lineas[0], self::VARIABLES, 'Línea 1 (contrapartida)');
        $this->assertFilaIgualAlExcel($excel[1], $lineas[1], self::VARIABLES, 'Línea 2 (producto)');
    }

    public function test_dual_propio_usuario_y_fecha_de_la_operacion(): void
    {
        $producto = $this->productoConStock(1);

        $respuesta = $this->registrar('salida', [['producto' => $producto->NOREG, 'cantidad' => 1]])->assertCreated();
        $dual = $respuesta->json('dual');
        $lineas = $this->lineas($dual);
        $noregs = array_column($lineas, 'NOREG');

        $this->assertSame($noregs, $respuesta->json('noregs'));
        $this->assertNotContains($dual, $noregs, 'El DUAL es un número propio de GENNROREG, no el NOREG de una línea.');
        $this->assertLessThan(min($noregs), $dual, 'El DUAL se pide antes que las líneas.');

        foreach ($lineas as $linea) {
            $this->assertSame(self::USUARIO_PRUEBAS, trim($linea['NICK']));
            $this->assertSame(self::USUARIO_PRUEBAS, trim($linea['CODIGO_VENDEDOR']));
            $this->assertSame(now()->toDateString(), substr((string) $linea['FECHA'], 0, 10));
            $this->assertStringEndsWith(trim($linea['DETALLE']), trim($linea['FECHADETALLE']));
        }
    }

    public function test_la_salida_descuenta_stock_y_la_entrada_lo_suma(): void
    {
        $producto = $this->productoConStock(3);
        $link = trim($producto->LINK);
        $antes = $this->stock($link);
        // En la copia CUENTAS.CANTIDAD de Mermas está desfasado (2 frente a 278 en REGISTRO);
        // el trigger lo recalcula como SUM(REGISTRO.CANTIDAD), así que se compara con esa suma.
        $mermasAntes = $this->sumaCantidad(self::CUENTA_MERMA);

        $this->registrar('salida', [['producto' => $producto->NOREG, 'cantidad' => 3]])->assertCreated();
        $this->assertSame(bcsub($antes, '3', 6), $this->stock($link), 'El trigger no descontó la salida.');
        $this->assertSame(bcadd($mermasAntes, '3', 6), $this->stock(self::CUENTA_MERMA), 'El trigger no recalculó Mermas.');

        $this->registrar('entrada', [['producto' => $producto->NOREG, 'cantidad' => '1.5']])->assertCreated();
        $this->assertSame(bcsub($antes, '1.5', 6), $this->stock($link), 'El trigger no sumó la entrada.');
    }

    public function test_varios_productos_en_un_documento_comparten_dual_y_suman_cero(): void
    {
        $a = $this->productoConStock(1);
        $b = $this->productoConStock(2, [trim($a->LINK)]);

        $respuesta = $this->registrar('salida', [
            ['producto' => $a->NOREG, 'cantidad' => 1],
            ['producto' => $b->NOREG, 'cantidad' => 2],
        ], documento: 'F001-77')->assertCreated();

        $dual = $respuesta->json('dual');
        $lineas = $this->lineas($dual);

        $this->assertCount(4, $lineas);
        $this->assertSame('0.000000', $this->sumaMonto($dual));
        $this->assertSame(
            [self::CUENTA_MERMA, trim($a->LINK), self::CUENTA_MERMA, trim($b->LINK)],
            array_map(fn ($l) => trim($l['ULINK']), $lineas),
        );
        foreach ($lineas as $linea) {
            $this->assertStringContainsString('Doc NºF001-77;', $linea['DETALLE']);
            $this->assertSame(3, (int) $linea['TIPO_SESION']);
        }
        // total = suma de los montos de las contrapartidas.
        $esperado = bcadd(bcmul('1', (string) $a->PC, 6), bcmul('2', (string) $b->PC, 6), 6);
        $this->assertSame(0, bccomp($esperado, (string) $respuesta->json('total'), 6));
    }

    public function test_sin_stock_suficiente_no_graba_nada(): void
    {
        $producto = $this->productoConStock(1);
        $link = trim($producto->LINK);
        $antes = [$this->stock($link), $this->filasDe($link)];
        $cantidad = bcadd($antes[0], '1', 0);

        $this->registrar('salida', [['producto' => $producto->NOREG, 'cantidad' => $cantidad]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.cantidad' => 'Stock insuficiente']);

        $this->assertSame($antes, [$this->stock($link), $this->filasDe($link)]);
    }

    public function test_el_mismo_producto_repetido_suma_para_validar_stock(): void
    {
        $producto = $this->productoConStock(2);
        $stock = (int) floor((float) $this->stock(trim($producto->LINK)));

        // Cada ítem cabe en el stock, pero juntos lo superan.
        $this->registrar('salida', [
            ['producto' => $producto->NOREG, 'cantidad' => $stock],
            ['producto' => $producto->NOREG, 'cantidad' => 1],
        ])->assertJsonValidationErrors('items.1.cantidad');
    }

    public function test_si_un_producto_falla_se_revierte_todo_el_documento(): void
    {
        $bueno = $this->productoConStock(1);
        $link = trim($bueno->LINK);
        $antes = [$this->stock($link), $this->filasDe($link), $this->filasDe(self::CUENTA_MERMA)];

        $this->registrar('salida', [
            ['producto' => $bueno->NOREG, 'cantidad' => 1],
            ['producto' => 999999999, 'cantidad' => 1],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.1.producto');

        $this->assertSame($antes, [$this->stock($link), $this->filasDe($link), $this->filasDe(self::CUENTA_MERMA)]);
    }

    public function test_no_acepta_una_cuenta_que_no_es_producto(): void
    {
        $utilidades = $this->cuenta('5932'); // ESPRODUCTO NULL

        $this->registrar('entrada', [['producto' => $utilidades->NOREG, 'cantidad' => 1]])
            ->assertJsonValidationErrors('items.0.producto');
    }

    public function test_el_texto_con_n_grado_y_tildes_vuelve_igual_desde_firebird(): void
    {
        $producto = $this->productoConStock(1);

        $dual = $this->registrar('salida', [['producto' => $producto->NOREG, 'cantidad' => 1]], glosa: 'AÑO Ó CAÍDA')
            ->assertCreated()->json('dual');

        [$contrapartida, $lineaProducto] = $this->lineas($dual);
        $this->assertStringStartsWith('Merma AÑO Ó CAÍDA Doc Nº123456; 1 ', $contrapartida['DETALLE']);
        $this->assertStringStartsWith('Stock Merma AÑO Ó CAÍDA Doc Nº123456; 1 ', $lineaProducto['DETALLE']);
    }
}
