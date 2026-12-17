<?php

namespace Tests\Integration;

use App\Support\CifradoLegacy;
use Database\Seeders\UsuarioAlmacenSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Requisito a: el seeder crea el usuario ALMACEN.PRUEBA (FBUSERSV4 no trae ninguno con rol ALMACEN)
 * con la clave cifrada como el legacy, y ese usuario entra solo a lo de almacén. Se revierte al terminar.
 */
class UsuarioAlmacenSeederTest extends EscrituraTestCase
{
    protected bool $autenticar = false;

    private function usuarios(): \Illuminate\Support\Collection
    {
        return DB::connection('firebird')->table('FBUSERSV4')->where('NICK', UsuarioAlmacenSeeder::USUARIO)->get();
    }

    public function test_crea_el_usuario_con_rol_almacen_y_clave_cifrada_legacy(): void
    {
        (new UsuarioAlmacenSeeder)->run();

        $usuarios = $this->usuarios();
        $this->assertCount(1, $usuarios);
        $this->assertSame('ALMACEN', trim($usuarios[0]->CATEGORIA));
        $this->assertSame(CifradoLegacy::encriptar(UsuarioAlmacenSeeder::CLAVE), trim($usuarios[0]->CLAVE));
        $this->assertNotSame(UsuarioAlmacenSeeder::CLAVE, trim($usuarios[0]->CLAVE), 'La clave no se guarda en texto plano.');
        $this->assertStringStartsNotWith('$2y$', trim($usuarios[0]->CLAVE), 'No se usa bcrypt.');
    }

    public function test_ejecutarlo_dos_veces_no_duplica_el_usuario(): void
    {
        (new UsuarioAlmacenSeeder)->run();
        (new UsuarioAlmacenSeeder)->run();

        $this->assertCount(1, $this->usuarios());
    }

    public function test_la_clave_cabe_en_fbusersv4(): void
    {
        $this->assertLessThanOrEqual(18, mb_strlen(CifradoLegacy::encriptar(UsuarioAlmacenSeeder::CLAVE)), 'CLAVE es VARCHAR(18).');
        $this->assertLessThanOrEqual(32, mb_strlen(UsuarioAlmacenSeeder::USUARIO), 'NICK es VARCHAR(32).');
    }

    public function test_el_usuario_almacen_ingresa_y_solo_ve_lo_de_almacen(): void
    {
        (new UsuarioAlmacenSeeder)->run();

        $this->post('/login', ['username' => mb_strtolower(UsuarioAlmacenSeeder::USUARIO), 'password' => UsuarioAlmacenSeeder::CLAVE])
            ->assertRedirect(route('almacen.create'));

        $this->assertAuthenticated();
        $this->assertSame('almacen', auth()->user()->rol);

        foreach (['/movimientos/nuevo', '/traslados/nuevo', '/ajuste-stock', '/almacen/nuevo'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/', '/cuentas', '/registros'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
