<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** Usuario con el que se autentican las pruebas (todo el sistema exige sesión). */
    public const USUARIO_PRUEBAS = 'PRUEBAS';

    /** Las pruebas de login lo ponen en false para probar como visitante. */
    protected bool $autenticar = true;

    /**
     * Las pruebas nunca usan la base de producción: apuntan a una copia restaurada con gbak
     * (por defecto storage/firebird/STORE_PRUEBAS.FDB, o DB_DATABASE_PRUEBAS).
     * Si la copia no existe, las pruebas de integración se omiten al no poder conectar.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $copia = env('DB_DATABASE_PRUEBAS') ?: str_replace('\\', '/', storage_path('firebird/STORE_PRUEBAS.FDB'));

        config(['database.connections.firebird.database' => $copia]);
        DB::purge('firebird');

        if ($this->autenticar) {
            // Usuario en memoria: no requiere la tabla users.
            $usuario = (new User)->forceFill(['id' => 0, 'username' => self::USUARIO_PRUEBAS, 'name' => 'Pruebas']);
            $this->actingAs($usuario);
        }
    }

    /** true solo si la conexión apunta a una copia de pruebas. */
    protected function usaBaseDePruebas(): bool
    {
        return str_contains(strtoupper((string) config('database.connections.firebird.database')), 'PRUEBAS');
    }
}
