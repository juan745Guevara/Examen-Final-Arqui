<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Buscador (Buscador.jpg) contra la copia de pruebas: almacenes, términos con ';' y código de barras.
 * Solo lectura (corre dentro de la transacción de EscrituraTestCase por uniformidad).
 */
class BuscarProductosTest extends EscrituraTestCase
{
    private const ALMACEN = '20801';

    private function buscar(string $q, string $almacen = self::ALMACEN)
    {
        return $this->getJson('/productos/buscar?'.http_build_query(['almacen' => $almacen, 'q' => $q]));
    }

    /** @return list<string> */
    private function links($respuesta): array
    {
        return array_column($respuesta->json(), 'LINK');
    }

    public function test_lista_los_almacenes_hijos_de_208(): void
    {
        $this->getJson('/almacenes')
            ->assertOk()
            ->assertJsonFragment(['LINK' => '20801', 'DETALLE' => 'Market Campo Verde']);
    }

    public function test_todos_los_terminos_separados_por_punto_y_coma_deben_cumplirse(): void
    {
        $this->cuenta('2080100000053');

        $ambos = $this->buscar('ajinomen;gallina')->assertOk();
        $this->assertContains('2080100000053', $this->links($ambos));
        $this->assertContains('2080100000054', $this->links($ambos));
        foreach ($ambos->json() as $fila) {
            $this->assertStringContainsStringIgnoringCase('ajinomen', $fila['DETALLE']);
            $this->assertStringContainsStringIgnoringCase('gallina', $fila['DETALLE']);
        }

        $picante = $this->links($this->buscar('Ajinomen; PICANTE'));
        $this->assertContains('2080100000054', $picante);
        $this->assertNotContains('2080100000053', $picante, 'Gallina 50g no contiene "picante".');
    }

    public function test_busca_por_codigo_de_barras(): void
    {
        $producto = $this->cuenta('2080100000053');

        $this->buscar(trim($producto->PRODUCTO))
            ->assertOk()
            ->assertJsonFragment(['LINK' => '2080100000053', 'PRODUCTO' => trim($producto->PRODUCTO)]);
    }

    public function test_devuelve_las_columnas_del_buscador_legacy(): void
    {
        $fila = $this->buscar('ajinomen;gallina')->json()[0];

        $this->assertSame(['NOREG', 'LINK', 'PRODUCTO', 'DETALLE', 'PU', 'PV', 'CANTIDAD', 'UNIDAD', 'PC'], array_keys($fila));
        $this->assertEquals(4.5, $fila['PU'], 'PU del buscador = CUENTAS.PU, como en Buscador.jpg.');
    }

    public function test_solo_devuelve_productos_del_almacen_elegido_y_maximo_50(): void
    {
        $respuesta = $this->buscar('a')->assertOk();
        $noregs = array_column($respuesta->json(), 'NOREG');

        $this->assertNotEmpty($noregs);
        $this->assertLessThanOrEqual(50, count($noregs));

        $fuera = DB::connection('firebird')->table('CUENTAS')->whereIn('NOREG', $noregs)
            ->where(fn ($q) => $q->where('ULINK', '<>', self::ALMACEN)->orWhere('ESPRODUCTO', '<>', 1)->orWhereNull('ESPRODUCTO'))
            ->count();
        $this->assertSame(0, $fuera, 'Devolvió cuentas que no son productos del almacén.');
    }

    public function test_sin_resultados_y_terminos_largos_responden_lista_vacia(): void
    {
        $this->buscar('zzzz_no_existe_zzzz')->assertOk()->assertExactJson([]);
        // Más largo que CUENTAS.PRODUCTO (18): no debe fallar con "string right truncation".
        $this->buscar(str_repeat('x', 40))->assertOk()->assertExactJson([]);
        $this->buscar(' ; ;')->assertOk()->assertExactJson([]);
    }

    public function test_almacen_inexistente_responde_422(): void
    {
        $this->buscar('ajinomen', '99999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['almacen' => 'El almacén no existe.']);
    }
}
