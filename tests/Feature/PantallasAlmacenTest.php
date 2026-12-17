<?php

namespace Tests\Feature;

use App\Services\Almacen\BuscarProductos;
use Tests\TestCase;

/**
 * Requisitos b y c: pantallas de entradas/salidas (formSalidas.jpg) y traslados (formTraslados.jpg),
 * usables desde celular o tablet. El buscador se simula: estas pruebas no consultan la base.
 */
class PantallasAlmacenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(BuscarProductos::class)
            ->shouldReceive('almacenes')
            ->andReturn(collect([['LINK' => '20801', 'DETALLE' => 'Market Campo Verde']]));
    }

    private function como(string $categoria): static
    {
        return $this->actingAs(self::usuario('USR_'.$categoria, $categoria));
    }

    public function test_entradas_y_salidas_tiene_los_campos_de_form_salidas(): void
    {
        $this->como('ALMACEN')->get('/movimientos/nuevo')
            ->assertOk()
            ->assertSee('name="viewport"', false)
            ->assertSee('Salida de productos')
            ->assertSeeInOrder(['Nº Doc', 'Fecha', 'Turno', 'Detalle Mov.', 'Detalle (glosa)', 'Producto', 'Cantidad'])
            ->assertSee('Merma')
            ->assertSeeInOrder(['Código', 'Movimiento', 'Cantidad', 'Producto', 'PU', 'Sub_Total'])
            ->assertSee('id="mov-total"', false)
            ->assertSee('id="mov-registrar"', false)
            ->assertSee('data-registrar="'.route('movimientos.store').'"', false)
            ->assertSee('js/movimientos.js', false);
    }

    public function test_el_combo_detalle_mov_usa_la_clave_que_acepta_la_api(): void
    {
        // movimientos.js envía tipo = valor de la opción elegida; POST /movimientos solo acepta las claves de
        // config('inventario.movimientos') (merma). Con value="0" la pantalla no puede registrar nada.
        $html = $this->como('ALMACEN')->get('/movimientos/nuevo')->getContent();
        preg_match('#<select id="mov-movimiento"[^>]*>(.*?)</select>#s', $html, $combo);
        preg_match_all('#<option value="([^"]*)" data-cuenta="([^"]*)"#', $combo[1] ?? '', $opciones, PREG_SET_ORDER);

        $this->assertNotEmpty($opciones, 'El combo Detalle Mov. no tiene opciones.');
        foreach ($opciones as [, $valor, $cuenta]) {
            $this->assertArrayHasKey($valor, config('inventario.movimientos'), "La opción de la cuenta $cuenta tiene value=\"$valor\", que la API rechaza.");
            $this->assertSame(config("inventario.movimientos.$valor.cuenta"), $cuenta);
        }
    }

    public function test_entradas_y_salidas_abre_en_salida_o_en_entrada(): void
    {
        $this->como('ALMACEN');

        $this->get('/movimientos/nuevo')->assertSee('value="salida" checked', false);
        $this->get('/movimientos/nuevo?tipo=entrada')->assertSee('value="entrada" checked', false);
        $this->get('/movimientos/nuevo?tipo=otro')->assertSee('value="salida" checked', false);
    }

    public function test_traslados_tiene_los_campos_de_form_traslados(): void
    {
        $this->como('ALMACEN')->get('/traslados/nuevo')
            ->assertOk()
            ->assertSee('name="viewport"', false)
            ->assertSee('Traslados entre almacenes')
            ->assertSee('id="tras-origen"', false)
            ->assertSee('id="tras-destino"', false)
            ->assertSeeInOrder(['Producto origen', 'Cuenta origen', 'Cantidad origen'])
            ->assertSeeInOrder(['Producto destino', 'Cuenta destino', 'Cantidad destino'])
            ->assertSee('id="tras-fecha"', false)
            ->assertSee('Trasladar')
            ->assertSee('data-trasladar="'.route('traslados.store').'"', false)
            ->assertSee('js/traslados.js', false);
    }

    public function test_ambas_pantallas_traen_el_buscador_con_el_almacen(): void
    {
        $this->como('ALMACEN');

        foreach (['/movimientos/nuevo', '/traslados/nuevo'] as $url) {
            $this->get($url)
                ->assertSee('id="buscador-productos"', false)
                ->assertSee('<option value="20801">20801 Market Campo Verde</option>', false)
                ->assertSee('id="buscador-q"', false);
        }
    }

    public function test_admin_tambien_entra_y_vendedor_no(): void
    {
        $this->como('ADMIN');
        $this->get('/movimientos/nuevo')->assertOk();
        $this->get('/traslados/nuevo')->assertOk();

        $this->como('VENDEDOR');
        $this->get('/movimientos/nuevo')->assertForbidden();
        $this->get('/traslados/nuevo')->assertForbidden();
    }

    /** HTML del menú (<nav>) de la página. */
    private function menu(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('#<nav[^>]*>(.*?)</nav>#s', $html, $nav);

        return $nav[1] ?? '';
    }

    public function test_el_menu_lleva_a_entradas_salidas_y_traslados(): void
    {
        foreach (['ALMACEN', 'ADMIN'] as $categoria) {
            $menu = $this->como($categoria)->menu('/movimientos/nuevo');

            $this->assertStringContainsString('href="'.route('movimientos.create').'"', $menu, "Menú de $categoria sin Entradas/Salidas.");
            $this->assertStringContainsString('href="'.route('traslados.create').'"', $menu, "Menú de $categoria sin Traslados.");
        }
    }

    public function test_el_menu_de_almacen_no_muestra_opciones_de_admin(): void
    {
        $menu = $this->como('ALMACEN')->menu('/traslados/nuevo');

        $this->assertStringNotContainsString('href="'.route('cuentas.index').'"', $menu);
        $this->assertStringNotContainsString('href="'.route('registros.index').'"', $menu);
        $this->assertStringNotContainsString('href="'.route('estado').'"', $menu);
        $this->assertStringContainsString('href="'.route('ajuste.index').'"', $menu);
    }

    /** Sigue el enlace del botón y verifica que el usuario ALMACEN puede abrir la página destino. */
    private function assertBotonLlevaAUnaPaginaPermitida(string $url, string $boton, string $caso): void
    {
        preg_match('#id="'.$boton.'" href="([^"]*)"#', $this->get($url)->getContent(), $enlace);
        $this->assertNotEmpty($enlace, "No se encontró el botón $boton en $url.");

        $this->assertNotSame(403, $this->get($enlace[1])->status(), "$caso: $boton de $url lleva a {$enlace[1]}, prohibida para ALMACEN.");
    }

    public function test_cerrar_y_cancelar_no_llevan_a_una_pantalla_prohibida_para_almacen(): void
    {
        $this->como('ALMACEN');

        // Caso 1: pantalla abierta directamente (sin página anterior): Laravel devuelve "/" (estado, solo ADMIN).
        $this->assertBotonLlevaAUnaPaginaPermitida('/movimientos/nuevo', 'mov-cancelar', 'Sin página anterior');
        $this->assertBotonLlevaAUnaPaginaPermitida('/traslados/nuevo', 'tras-cerrar', 'Sin página anterior');
    }

    public function test_cerrar_y_cancelar_no_vuelven_a_una_pagina_que_dio_403(): void
    {
        $this->como('ALMACEN');

        // Caso 2: el usuario abrió un enlace viejo a /cuentas (403) y luego fue a la pantalla desde el menú.
        foreach (['/movimientos/nuevo' => 'mov-cancelar', '/traslados/nuevo' => 'tras-cerrar'] as $url => $boton) {
            $this->get('/cuentas')->assertForbidden();
            $this->assertBotonLlevaAUnaPaginaPermitida($url, $boton, 'Después de un 403');
        }
    }
}
