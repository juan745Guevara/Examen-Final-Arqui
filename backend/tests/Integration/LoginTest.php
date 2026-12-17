<?php

namespace Tests\Integration;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;
use Throwable;

/**
 * Login real contra la tabla "users" de la copia de pruebas (migrada y con el seeder ADMIN).
 */
class LoginTest extends TestCase
{
    protected bool $autenticar = false;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $existe = DB::connection('firebird')->getSchemaBuilder()->hasTable('users');
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        if (! $existe) {
            $this->markTestSkipped('Falta la tabla users en la copia: ejecuta php artisan migrate --seed contra STORE_PRUEBAS.');
        }

        RateLimiter::clear(AdminSeeder::USUARIO.'|127.0.0.1');
    }

    public function test_el_seeder_creo_al_admin_con_clave_cifrada(): void
    {
        $admin = User::where('username', AdminSeeder::USUARIO)->first();

        $this->assertNotNull($admin);
        $this->assertNotSame(AdminSeeder::CLAVE_INICIAL, $admin->password);
        $this->assertStringStartsWith('$2y$', $admin->password);
    }

    public function test_admin_ingresa_con_su_clave(): void
    {
        $this->post('/login', ['username' => 'ADMIN', 'password' => 'Abcd1234$'])
            ->assertRedirect(route('cuentas.index'));

        $this->assertAuthenticated();
        $this->assertSame('ADMIN', auth()->user()->username);

        $this->get('/cuentas')->assertOk()->assertSee('ADMIN')->assertSee('Salir');
    }

    public function test_el_usuario_no_distingue_mayusculas(): void
    {
        $this->post('/login', ['username' => ' admin ', 'password' => 'Abcd1234$']);

        $this->assertAuthenticated();
    }

    public function test_la_clave_si_distingue_mayusculas(): void
    {
        $this->post('/login', ['username' => 'ADMIN', 'password' => 'abcd1234$'])
            ->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);

        $this->assertGuest();
    }

    public function test_usuario_inexistente(): void
    {
        $this->post('/login', ['username' => 'NO_EXISTE', 'password' => 'Abcd1234$'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_vuelve_a_la_pagina_que_pidio(): void
    {
        $this->get('/registros')->assertRedirect('/login');

        $this->post('/login', ['username' => 'ADMIN', 'password' => 'Abcd1234$'])
            ->assertRedirect('/registros');
    }

    public function test_bloquea_tras_varios_intentos_fallidos(): void
    {
        for ($i = 0; $i < LoginController::MAX_INTENTOS; $i++) {
            $this->post('/login', ['username' => 'ADMIN', 'password' => 'incorrecta']);
        }

        // Ni la clave correcta pasa mientras dura el bloqueo.
        $this->post('/login', ['username' => 'ADMIN', 'password' => 'Abcd1234$'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('username'));
    }

    public function test_mantener_sesion_guarda_remember_token(): void
    {
        $this->post('/login', ['username' => 'ADMIN', 'password' => 'Abcd1234$', 'recordar' => '1'])
            ->assertCookie(auth()->guard()->getRecallerName());

        $this->assertNotEmpty(User::where('username', 'ADMIN')->value('remember_token'));
    }

    public function test_salir_cierra_la_sesion(): void
    {
        $this->post('/login', ['username' => 'ADMIN', 'password' => 'Abcd1234$']);
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/cuentas')->assertRedirect('/login');
    }

    public function test_crear_usuario_devuelve_el_id_del_generador(): void
    {
        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Solo escribe en la copia de pruebas.');
        }

        DB::connection('firebird')->beginTransaction();

        try {
            $usuario = User::create(['username' => 'prueba_id', 'name' => 'Prueba', 'password' => 'secreto123']);

            $this->assertIsInt($usuario->id);
            $this->assertGreaterThan(0, $usuario->id);
            $this->assertSame('PRUEBA_ID', $usuario->username);
            $this->assertSame($usuario->id, User::where('username', 'PRUEBA_ID')->value('id'));
        } finally {
            DB::connection('firebird')->rollBack();
        }

        $this->assertNull(User::where('username', 'PRUEBA_ID')->first());
    }
}
