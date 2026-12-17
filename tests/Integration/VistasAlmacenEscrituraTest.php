<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Requisitos b, c y d con los datos tal como los envían las pantallas (public/js/movimientos.js y traslados.js):
 * productos por LINK o NOREG, el combo "Detalle Mov." de la pantalla y almacenes de origen/destino.
 * Contra la copia de pruebas; todo se revierte al terminar.
 */
class VistasAlmacenEscrituraTest extends EscrituraTestCase
{
    private const ORIGEN = '2080100000053';

    private const DESTINO = '2080100000054';

    /**
     * De punta a punta: abre la pantalla, toma el valor real del combo "Detalle Mov." y envía exactamente
     * lo que arma public/js/movimientos.js al pulsar Registrar (sentido, tipo = valor del combo, glosa,
     * producto = id numérico que devuelve el buscador).
     */
    public function test_la_pantalla_de_entradas_y_salidas_puede_registrar(): void
    {
        $producto = $this->cuenta(self::ORIGEN);
        $html = $this->get('/movimientos/nuevo')->assertOk()->getContent();
        preg_match('#<select id="mov-movimiento"[^>]*>.*?<option value="([^"]*)"#s', $html, $opcion);
        $this->assertNotEmpty($opcion, 'El combo Detalle Mov. no tiene opciones.');

        $respuesta = $this->postJson('/movimientos', [
            'sentido' => 'salida',
            'tipo' => $opcion[1],
            'glosa' => 'POR CONTEO EN PRODUCTOS',
            'documento' => '123456',
            'fecha' => now()->toDateString(),
            'turno' => 1,
            'items' => [['producto' => (int) $producto->NOREG, 'cantidad' => 1]],
        ]);

        $respuesta->assertCreated();
        $lineas = $this->lineas($respuesta->json('dual'));
        $this->assertSame(['593109', self::ORIGEN], array_map(fn ($l) => trim($l['ULINK']), $lineas));
        $this->assertStringStartsWith('Merma POR CONTEO EN PRODUCTOS Doc Nº123456;', $lineas[0]['DETALLE']);
    }

    /** Formato anterior de movimientos.js (tipo = salida|entrada, movimiento = cuenta): el controlador lo sigue aceptando. */
    private function movimientoDeLaVista(array $cambios = []): array
    {
        return array_replace([
            'tipo' => 'salida',
            'documento' => '123456',
            'fecha' => now()->toDateString(),
            'turno' => '2',
            'movimiento' => '593109',
            'movimiento_nombre' => 'Merma',
            'detalle' => 'POR CONTEO EN PRODUCTOS',
            'items' => [['producto' => self::ORIGEN, 'cantidad' => 1, 'pu' => 99]],
        ], $cambios);
    }

    /** Cuerpo que arma traslados.js al pulsar Trasladar. */
    private function trasladoDeLaVista(array $cambios = []): array
    {
        return array_replace([
            'origen' => self::ORIGEN,
            'destino' => self::DESTINO,
            'cantidad_origen' => 1,
            'cantidad_destino' => 1,
            'fecha' => now()->toDateString(),
            'almacen_origen' => '20801',
            'almacen_destino' => '20801',
        ], $cambios);
    }

    public function test_la_salida_desde_la_vista_graba_igual_que_desde_la_api(): void
    {
        $this->cuenta(self::ORIGEN);
        $vista = $this->lineas($this->postJson('/movimientos', $this->movimientoDeLaVista())->assertCreated()->json('dual'));

        $api = $this->lineas($this->postJson('/movimientos', [
            'sentido' => 'salida', 'tipo' => 'merma', 'glosa' => 'POR CONTEO EN PRODUCTOS', 'documento' => '123456',
            'items' => [['producto' => self::ORIGEN, 'cantidad' => 1]],
        ])->assertCreated()->json('dual'));

        $sinVariables = fn (array $l) => array_diff_key($l, array_flip(['NOREG', 'DUAL']));
        $this->assertSame(array_map($sinVariables, $api), array_map($sinVariables, $vista));
    }

    public function test_la_vista_no_impone_turno_ni_precio(): void
    {
        $producto = $this->cuenta(self::ORIGEN);

        $lineas = $this->lineas($this->postJson('/movimientos', $this->movimientoDeLaVista())->assertCreated()->json('dual'));

        foreach ($lineas as $linea) {
            $this->assertSame(0, (int) $linea['TURNO'], 'El legacy graba TURNO 0 aunque la vista envíe otro turno.');
            $this->assertSame(0, bccomp((string) $producto->PC, (string) $linea['PC'], 6), 'El costo sale de CUENTAS, no del "pu" de la vista.');
        }
    }

    public function test_la_entrada_desde_la_vista_suma_stock(): void
    {
        $antes = $this->stock(self::ORIGEN);

        $this->postJson('/movimientos', $this->movimientoDeLaVista(['tipo' => 'entrada', 'items' => [['producto' => self::ORIGEN, 'cantidad' => 2]]]))
            ->assertCreated();

        $this->assertSame(bcadd($antes, '2', 6), $this->stock(self::ORIGEN));
    }

    public function test_ya_no_acepta_cuentas_contables_como_producto(): void
    {
        // Antes de ProductoAlmacen, 593109 (Mermas, ESPRODUCTO = 1) se aceptaba como producto.
        $antes = $this->filasDe('593109');

        $this->postJson('/movimientos', $this->movimientoDeLaVista(['tipo' => 'entrada', 'items' => [['producto' => '593109', 'cantidad' => 1]]]))
            ->assertJsonValidationErrors('items.0.producto');
        $this->postJson('/traslados', $this->trasladoDeLaVista(['origen' => '593109', 'almacen_origen' => null]))
            ->assertJsonValidationErrors('origen');

        $this->assertSame($antes, $this->filasDe('593109'));
    }

    public function test_el_traslado_desde_la_vista_por_link_y_almacen(): void
    {
        $antes = [$this->stock(self::ORIGEN), $this->stock(self::DESTINO)];

        $respuesta = $this->postJson('/traslados', $this->trasladoDeLaVista())->assertCreated();
        $lineas = $this->lineas($respuesta->json('dual'));

        $this->assertCount(3, $lineas);
        $this->assertSame([self::ORIGEN, self::DESTINO, self::DESTINO], array_map(fn ($l) => trim($l['ULINK']), $lineas));
        $this->assertSame(bcsub($antes[0], '1', 6), $this->stock(self::ORIGEN));
        $this->assertSame(bcadd($antes[1], '1', 6), $this->stock(self::DESTINO));
    }

    public function test_el_traslado_con_el_formato_actual_de_traslados_js(): void
    {
        // traslados.js envía origen/destino = id numérico (NOREG) del buscador y el almacén de cada lado.
        $origen = $this->cuenta(self::ORIGEN);
        $destino = $this->cuenta(self::DESTINO);

        $respuesta = $this->postJson('/traslados', $this->trasladoDeLaVista([
            'origen' => (int) $origen->NOREG,
            'destino' => (int) $destino->NOREG,
        ]))->assertCreated();

        $lineas = $this->lineas($respuesta->json('dual'));
        $this->assertSame([self::ORIGEN, self::DESTINO, self::DESTINO], array_map(fn ($l) => trim($l['ULINK']), $lineas));
        $this->assertSame('TRASLADO A Ajinomen Gallina Picante 50g', trim($lineas[0]['DETALLE']));
    }

    public function test_traslado_con_producto_de_otro_almacen_no_graba_nada(): void
    {
        $antes = [$this->filasDe(self::ORIGEN), $this->filasDe(self::DESTINO)];

        $this->postJson('/traslados', $this->trasladoDeLaVista(['almacen_destino' => '20899']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destino' => 'no pertenece al almacén 20899']);

        $this->assertSame($antes, [$this->filasDe(self::ORIGEN), $this->filasDe(self::DESTINO)]);
    }

    public function test_el_mismo_producto_por_link_y_por_noreg_no_se_puede_trasladar_a_si_mismo(): void
    {
        $origen = $this->cuenta(self::ORIGEN);

        // "different:origen" no lo detecta (valores distintos), lo detecta el servicio al leer los productos.
        $this->postJson('/traslados', $this->trasladoDeLaVista(['destino' => (int) $origen->NOREG]))
            ->assertJsonValidationErrors(['destino' => 'distinto del origen']);
        $this->assertSame(0, DB::connection('firebird')->table('REGISTRO')->where('NICK', self::USUARIO_PRUEBAS)->count());
    }
}
