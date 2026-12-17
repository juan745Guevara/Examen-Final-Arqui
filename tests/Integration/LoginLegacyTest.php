<?php

namespace Tests\Integration;

use App\Auth\LegacyUserProvider;
use App\Support\CifradoLegacy;
use App\Support\Rol;
use Illuminate\Support\Facades\DB;

/**
 * Requisito a: login con el usuario y la clave del sistema anterior (FBUSERSV4 + cifrado.pas) y roles.
 * Los usuarios de prueba se insertan dentro de la transacción y se revierten al terminar.
 */
class LoginLegacyTest extends EscrituraTestCase
{
    protected bool $autenticar = false;

    private const CLAVE = 'Clave#2026';

    private function crearUsuario(string $nick, ?string $categoria, string $clave = self::CLAVE): void
    {
        DB::connection('firebird')->table('FBUSERSV4')->insert([
            'NICK' => $nick,
            'CATEGORIA' => $categoria,
            'CLAVE' => CifradoLegacy::encriptar($clave),
            'NOMBRE' => 'Prueba',
            'APELLIDOPAT' => 'Automatica',
        ]);
    }

    private function ingresar(string $usuario, string $clave = self::CLAVE)
    {
        return $this->post('/login', ['username' => $usuario, 'password' => $clave]);
    }

    public function test_admin_ingresa_con_su_clave_legacy_y_va_a_cuentas(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');

        $this->ingresar('ZZ_ADMIN')->assertRedirect(route('cuentas.index'));

        $this->assertAuthenticated();
        $this->assertSame('ZZ_ADMIN', auth()->user()->username);
        $this->assertSame(Rol::ADMIN, auth()->user()->rol);
    }

    public function test_almacen_ingresa_va_a_almacen_y_no_entra_a_cuentas(): void
    {
        $this->crearUsuario('ZZ_ALMA', 'ALMACEN');

        $this->ingresar('ZZ_ALMA')->assertRedirect(route('almacen.create'));

        $this->get('/almacen/nuevo')->assertOk();
        $this->get('/cuentas')->assertForbidden();
        $this->get('/registros')->assertForbidden();
    }

    public function test_el_usuario_no_distingue_mayusculas_y_la_clave_si(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');

        $this->ingresar('zz_admin  ')->assertRedirect(route('cuentas.index'));
        auth()->logout();

        $this->ingresar('ZZ_ADMIN', mb_strtolower(self::CLAVE))->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_clave_incorrecta_o_usuario_inexistente_no_ingresan(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');

        $this->ingresar('ZZ_ADMIN', 'otra')->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);
        $this->ingresar('ZZ_NO_EXISTE')->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);
        $this->assertGuest();
    }

    public function test_no_acepta_la_clave_ya_cifrada(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');

        $this->ingresar('ZZ_ADMIN', CifradoLegacy::encriptar(self::CLAVE))->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_una_categoria_sin_rol_web_no_ingresa(): void
    {
        $this->crearUsuario('ZZ_VEND', 'VENDEDOR');
        $this->crearUsuario('ZZ_SINCAT', null);

        $this->ingresar('ZZ_VEND')->assertSessionHasErrors(['username' => 'Tu usuario no tiene acceso al sistema web.']);
        $this->assertGuest();
        $this->ingresar('ZZ_SINCAT')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_cinco_intentos_fallidos_bloquean_el_usuario(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');

        for ($i = 0; $i < 5; $i++) {
            $this->ingresar('ZZ_ADMIN', 'mala');
        }

        // Aun con la clave correcta: el mensaje dice cuántos segundos faltan.
        $this->ingresar('ZZ_ADMIN')->assertSessionHasErrors('username');
        $this->assertStringStartsWith('Demasiados intentos.', session('errors')->first('username'));
        $this->assertGuest();
    }

    public function test_el_login_no_modifica_fbusersv4(): void
    {
        $this->crearUsuario('ZZ_ADMIN', 'ADMIN');
        $antes = (array) DB::connection('firebird')->table('FBUSERSV4')->where('NICK', 'ZZ_ADMIN')->first();

        $this->ingresar('ZZ_ADMIN')->assertRedirect();
        $this->post('/logout')->assertRedirect('/login');

        $this->assertSame($antes, (array) DB::connection('firebird')->table('FBUSERSV4')->where('NICK', 'ZZ_ADMIN')->first());
    }

    public function test_los_usuarios_reales_de_fbusersv4_se_leen_con_su_rol(): void
    {
        $provider = app(LegacyUserProvider::class);
        // Esta prueba no crea usuarios: todos los de la tabla son los reales de la copia.
        $reales = DB::connection('firebird')->table('FBUSERSV4')->get();

        $this->assertNotEmpty($reales, 'FBUSERSV4 está vacía en la copia.');
        foreach ($reales as $real) {
            $usuario = $provider->retrieveByCredentials(['username' => mb_strtolower(trim($real->NICK))]);

            $this->assertNotNull($usuario, "No se encontró {$real->NICK}.");
            $this->assertSame(Rol::deCategoria($real->CATEGORIA), $usuario->rol);
        }
    }

    public function test_usuario_demasiado_largo_no_consulta_la_base(): void
    {
        $this->assertNull(app(LegacyUserProvider::class)->retrieveByCredentials(['username' => str_repeat('A', 40)]));
    }
}
