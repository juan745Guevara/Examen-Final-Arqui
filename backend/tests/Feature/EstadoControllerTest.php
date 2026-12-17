<?php

namespace Tests\Feature;

use App\Services\EstadoBaseDatos;
use Tests\TestCase;

/**
 * Prueba las rutas y el controlador simulando el servicio (no requiere la base).
 */
class EstadoControllerTest extends TestCase
{
    private function simularEstado(bool $conectado): void
    {
        $this->mock(EstadoBaseDatos::class)->shouldReceive('verificar')->andReturn([
            'conectado' => $conectado,
            'conexion' => 'firebird',
            'base' => $conectado ? 'C:\\ECORSASOFT\\STORE.FDB' : null,
            'charset' => $conectado ? 'WIN1252' : null,
            'ods' => $conectado ? '11.2' : null,
            'fecha_servidor' => $conectado ? '2026-12-05 10:00:00' : null,
            'error' => $conectado ? null : 'detalle interno',
        ]);
    }

    public function test_la_pagina_de_inicio_muestra_conexion_correcta(): void
    {
        $this->simularEstado(true);

        $this->get('/')
            ->assertOk()
            ->assertSee('Conectado a Firebird')
            ->assertSee('name="viewport"', false)
            ->assertSee('11.2');
    }

    public function test_la_pagina_de_inicio_muestra_falta_de_conexion(): void
    {
        $this->simularEstado(false);

        $this->get('/')->assertOk()->assertSee('Sin conexión a Firebird');
    }

    public function test_el_endpoint_json_devuelve_200_si_hay_conexion(): void
    {
        $this->simularEstado(true);

        $this->getJson('/estado')
            ->assertOk()
            ->assertJson(['conectado' => true, 'conexion' => 'firebird', 'ods' => '11.2']);
    }

    public function test_el_endpoint_json_devuelve_503_y_oculta_el_error_en_produccion(): void
    {
        config(['app.debug' => false]);
        $this->simularEstado(false);

        $this->getJson('/estado')
            ->assertStatus(503)
            ->assertJson(['conectado' => false, 'error' => 'No se pudo conectar con la base de datos.'])
            ->assertDontSee('detalle interno');
    }
}
