<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * La validación se ejecuta antes de consultar la base, así que no requiere Firebird.
 */
class ValidacionFiltrosTest extends TestCase
{
    public function test_registros_rechaza_fecha_invalida(): void
    {
        $this->get('/registros?desde=05/12/2026')->assertSessionHasErrors('desde');
    }

    public function test_registros_rechaza_rango_invertido(): void
    {
        $this->get('/registros?desde=2026-12-05&hasta=2026-12-01')->assertSessionHasErrors('hasta');
    }

    public function test_registros_rechaza_documento_demasiado_largo(): void
    {
        $this->get('/registros?numop='.str_repeat('X', 17))->assertSessionHasErrors('numop');
    }

    public function test_cuentas_rechaza_tipo_desconocido(): void
    {
        $this->get('/cuentas?tipo=otro')->assertSessionHasErrors('tipo');
    }

    public function test_cuentas_rechaza_busqueda_demasiado_larga(): void
    {
        $this->get('/cuentas?q='.str_repeat('a', 101))->assertSessionHasErrors('q');
    }

    public function test_las_rutas_de_detalle_solo_aceptan_numeros(): void
    {
        $this->get('/cuentas/abc')->assertNotFound();
        $this->get('/registros/1;drop')->assertNotFound();
    }
}
