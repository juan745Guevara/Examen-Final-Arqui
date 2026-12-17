<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * Pruebas contra la base real store.fdb (solo lectura).
 * Se omiten automáticamente si el servidor Firebird no está disponible
 * o si las credenciales del .env no son válidas.
 */
class FirebirdConexionRealTest extends TestCase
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

    public function test_puede_consultar_rdb_database(): void
    {
        $fila = DB::connection('firebird')->selectOne('SELECT 1 AS UNO FROM RDB$DATABASE');

        $this->assertEquals(1, ((array) $fila)['UNO']);
    }

    public function test_la_base_contiene_tablas_de_usuario(): void
    {
        $total = DB::connection('firebird')->selectOne(
            'SELECT COUNT(*) AS TOTAL FROM RDB$RELATIONS WHERE RDB$SYSTEM_FLAG = 0 AND RDB$VIEW_BLR IS NULL'
        );

        $this->assertGreaterThan(0, (int) ((array) $total)['TOTAL'], 'store.fdb no tiene tablas de usuario.');
    }

    public function test_el_query_builder_ejecuta_first_skip(): void
    {
        $filas = DB::connection('firebird')->table('RDB$RELATIONS')
            ->select('RDB$RELATION_NAME')
            ->limit(2)
            ->offset(1)
            ->get();

        $this->assertCount(2, $filas);
    }

    public function test_el_servicio_de_estado_reporta_conectado(): void
    {
        $estado = app(\App\Services\EstadoBaseDatos::class)->verificar();

        $this->assertTrue($estado['conectado'], (string) $estado['error']);
        $this->assertNotNull($estado['ods']);
    }
}
