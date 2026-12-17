<?php

namespace Tests\Integration;

use App\Models\Cuenta;
use App\Models\Registro;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * Pruebas de solo lectura contra CUENTAS y REGISTRO de store.fdb.
 * Toman los datos de la propia base, así que no dependen de registros concretos.
 */
class CuentasRegistroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection('firebird')->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('Firebird no disponible: '.$e->getMessage());
        }
    }

    private function productoConMovimientos(): Cuenta
    {
        $ultimo = Registro::query()
            ->whereNotNull('PRODUCTO')
            ->whereNotNull('ULINK')
            ->orderByDesc('NOREG')
            ->first(['NOREG', 'ULINK']);

        $producto = $ultimo?->cuenta;

        if (! $producto) {
            $this->markTestSkipped('No hay movimientos de productos en REGISTRO.');
        }

        return $producto;
    }

    public function test_los_textos_llegan_en_utf8_valido(): void
    {
        $this->assertSame('UTF8', strtoupper((string) config('database.connections.firebird.charset')),
            'Usa DB_CHARSET=UTF8: Firebird convierte desde WIN1252 y el navegador recibe UTF-8.');

        $invalidos = Cuenta::query()->pluck('DETALLE')
            ->reject(fn ($texto) => $texto === null || mb_check_encoding($texto, 'UTF-8'));

        $this->assertCount(0, $invalidos, 'Hay descripciones que no son UTF-8: '.$invalidos->take(3)->implode(' | '));
    }

    public function test_listado_de_productos(): void
    {
        $producto = Cuenta::query()->tipo('productos')->orderBy('DETALLE')->first(['NOREG', 'DETALLE']);

        $this->get('/cuentas')
            ->assertOk()
            ->assertSee('Cuentas y productos')
            ->assertSee(route('cuentas.show', $producto->NOREG), false);
    }

    public function test_busqueda_de_cuentas(): void
    {
        $producto = $this->productoConMovimientos();

        $this->get('/cuentas?tipo=todos&q='.urlencode($producto->DETALLE))
            ->assertOk()
            ->assertSee($producto->DETALLE);
    }

    public function test_listado_de_cuentas_contables_pagina(): void
    {
        $this->get('/cuentas?tipo=cuentas&page=2')->assertOk()->assertSee('Página 2');
    }

    public function test_detalle_de_producto_con_movimientos(): void
    {
        $producto = $this->productoConMovimientos();

        $this->get(route('cuentas.show', $producto->NOREG))
            ->assertOk()
            ->assertSee($producto->DETALLE)
            ->assertSee('Movimientos')
            ->assertDontSee('Sin movimientos registrados');
    }

    public function test_detalle_de_cuenta_con_subcuentas(): void
    {
        $padre = Cuenta::query()
            ->whereIn('LINK', Cuenta::query()->select('ULINK')->whereNotNull('ULINK'))
            ->tipo('cuentas')
            ->first(['NOREG', 'LINK']);

        $this->assertNotNull($padre);
        $this->get(route('cuentas.show', $padre->NOREG))->assertOk()->assertSee('Subcuentas');
    }

    public function test_listado_de_registro_por_defecto(): void
    {
        $this->get('/registros')->assertOk()->assertSee('Registro de movimientos');
    }

    public function test_registro_filtrado_por_documento(): void
    {
        $registro = Registro::query()->whereNotNull('NUMOP')->where('NUMOP', '<>', '')
            ->orderByDesc('NOREG')->first(['NOREG', 'NUMOP']);

        if (! $registro) {
            $this->markTestSkipped('No hay movimientos con NUMOP.');
        }

        $this->get('/registros?numop='.urlencode($registro->NUMOP))
            ->assertOk()
            ->assertSee(route('registros.show', $registro->NOREG), false);
    }

    public function test_detalle_de_registro_muestra_la_operacion(): void
    {
        $registro = Registro::query()->whereNotNull('PRODUCTO')->where('DUAL', '>', 0)
            ->orderByDesc('NOREG')->first(['NOREG', 'DUAL', 'DETALLE']);

        if (! $registro) {
            $this->markTestSkipped('No hay operaciones con DUAL.');
        }

        $lineas = Registro::where('DUAL', $registro->DUAL)->count();

        $respuesta = $this->get(route('registros.show', $registro->NOREG))->assertOk()->assertSee($registro->DETALLE);

        if ($lineas > 1) {
            $respuesta->assertSee('Líneas de la operación');
        }
    }

    public function test_detalle_inexistente_devuelve_404(): void
    {
        $this->get('/cuentas/999999999')->assertNotFound();
        $this->get('/registros/999999999')->assertNotFound();
    }

    public function test_la_relacion_cuenta_registros_coincide_con_sql_directo(): void
    {
        $producto = $this->productoConMovimientos();

        $esperado = (int) DB::connection('firebird')
            ->selectOne('SELECT COUNT(*) AS N FROM REGISTRO WHERE ULINK = ?', [$producto->LINK])->N;

        $this->assertSame($esperado, $producto->registros()->count());
    }
}
