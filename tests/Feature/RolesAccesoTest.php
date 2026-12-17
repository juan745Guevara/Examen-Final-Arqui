<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Requisito a: ADMIN accede a todo; ALMACEN solo a ajuste de stock, traslados y almacenes (entradas/salidas);
 * cualquier otra CATEGORIA (p. ej. VENDEDOR) a nada. El rol se verifica antes de consultar la base.
 */
class RolesAccesoTest extends TestCase
{
    /** Rutas solo de ADMIN: método, URL. */
    private const SOLO_ADMIN = [
        ['GET', '/'],
        ['GET', '/estado'],
        ['GET', '/cuentas'],
        ['GET', '/cuentas/1'],
        ['GET', '/registros'],
        ['GET', '/registros/1'],
    ];

    /** Rutas de ALMACEN (y ADMIN). */
    private const ALMACEN = [
        ['GET', '/almacen/nuevo'],
        ['GET', '/almacen/productos?q=x'],
        ['POST', '/almacen'],
        ['GET', '/ajuste-stock'],
        ['GET', '/ajuste-stock/productos?q=x'],
        ['POST', '/ajuste-stock'],
        ['GET', '/movimientos/nuevo'],
        ['GET', '/traslados/nuevo'],
        ['GET', '/movimientos/tipos'],
        ['POST', '/movimientos'],
        ['POST', '/traslados'],
        ['GET', '/almacenes'],
        ['GET', '/productos/buscar'],
    ];

    private function como(string $categoria): static
    {
        return $this->actingAs(self::usuario('USR_'.$categoria, $categoria));
    }

    public function test_almacen_no_entra_a_las_opciones_de_admin(): void
    {
        $this->como('ALMACEN');

        foreach (self::SOLO_ADMIN as [$metodo, $url]) {
            $this->json($metodo, $url)->assertForbidden();
        }
    }

    public function test_una_categoria_sin_rol_no_entra_a_nada(): void
    {
        $this->como('VENDEDOR');

        foreach ([...self::SOLO_ADMIN, ...self::ALMACEN] as [$metodo, $url]) {
            $this->json($metodo, $url)->assertForbidden();
        }
    }

    public function test_almacen_si_entra_a_entradas_salidas_traslados_y_buscador(): void
    {
        $this->como('ALMACEN');

        $this->getJson('/movimientos/tipos')->assertOk();
        // Sin datos la validación responde 422: pasó el control de rol.
        $this->postJson('/movimientos', [])->assertUnprocessable();
        $this->postJson('/traslados', [])->assertUnprocessable();
        $this->getJson('/productos/buscar')->assertUnprocessable();
        $this->postJson('/ajuste-stock', [])->assertUnprocessable();
    }

    public function test_admin_entra_a_las_opciones_de_almacen(): void
    {
        $this->como('ADMIN');

        $this->getJson('/movimientos/tipos')->assertOk();
        $this->postJson('/movimientos', [])->assertUnprocessable();
        $this->postJson('/traslados', [])->assertUnprocessable();
        $this->getJson('/productos/buscar')->assertUnprocessable();
    }

    public function test_el_middleware_deja_pasar_a_admin_en_todo_y_a_almacen_solo_en_lo_suyo(): void
    {
        Route::middleware(['web', 'auth', 'rol:admin'])->get('/_prueba/admin', fn () => 'ok');
        Route::middleware(['web', 'auth', 'rol:almacen'])->get('/_prueba/almacen', fn () => 'ok');

        $this->como('ADMIN');
        $this->get('/_prueba/admin')->assertOk();
        $this->get('/_prueba/almacen')->assertOk();

        $this->como('ALMACEN');
        $this->get('/_prueba/admin')->assertForbidden();
        $this->get('/_prueba/almacen')->assertOk();

        $this->como('VENDEDOR');
        $this->get('/_prueba/almacen')->assertForbidden();
    }

    public function test_el_rol_se_lee_sin_distinguir_mayusculas(): void
    {
        $this->como('almacen');

        $this->getJson('/movimientos/tipos')->assertOk();
        $this->getJson('/cuentas')->assertForbidden();
    }

    public function test_todas_las_rutas_con_sesion_exigen_un_rol(): void
    {
        $sinRol = [];

        foreach (Route::getRoutes() as $ruta) {
            $middleware = $ruta->gatherMiddleware();

            if (! in_array('auth', $middleware, true) || $ruta->uri() === 'logout') {
                continue;
            }

            if (! array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'rol:'))) {
                $sinRol[] = implode('|', $ruta->methods()).' '.$ruta->uri();
            }
        }

        $this->assertSame([], $sinRol, 'Rutas con sesión pero sin control de rol.');
    }

    public function test_sin_sesion_las_rutas_nuevas_piden_login(): void
    {
        auth()->logout();

        foreach (['/movimientos/tipos', '/almacenes', '/productos/buscar?almacen=20801&q=x'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->postJson('/movimientos', [])->assertUnauthorized();
        $this->postJson('/traslados', [])->assertUnauthorized();
    }
}
