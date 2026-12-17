<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Login y protección de rutas, sin consultar la base (las credenciales reales se prueban en Integration).
 */
class LoginTest extends TestCase
{
    protected bool $autenticar = false;

    public function test_la_pantalla_de_login_se_muestra(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('name="username"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="viewport"', false)
            ->assertSee('Ingresar')
            ->assertDontSee('name="recordar"', false);
    }

    public function test_las_paginas_del_sistema_exigen_sesion(): void
    {
        foreach (['/', '/estado', '/cuentas', '/cuentas/1', '/registros', '/registros/1', '/almacen/nuevo', '/almacen/productos?q=x'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->post('/almacen')->assertRedirect('/login');
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_el_endpoint_json_responde_401_sin_sesion(): void
    {
        $this->getJson('/estado')->assertUnauthorized();
    }

    public function test_valida_campos_requeridos(): void
    {
        $this->from('/login')->post('/login', [])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['username', 'password']);
    }

    public function test_rechaza_usuario_demasiado_largo(): void
    {
        $this->post('/login', ['username' => str_repeat('A', 33), 'password' => 'x'])
            ->assertSessionHasErrors('username');
    }

    public function test_un_usuario_autenticado_no_ve_el_login(): void
    {
        $this->actingAs(self::usuario('X', 'ADMIN'));
        $this->get('/login')->assertRedirect(route('cuentas.index'));

        $this->actingAs(self::usuario('Y', 'ALMACEN'));
        $this->get('/login')->assertRedirect(route('almacen.create'));
    }
}
