<?php

namespace Tests\Integration;

use App\Database\FirebirdConnection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * Comprueba que DB::transaction() revierte de verdad en Firebird (ver App\Database\FirebirdConnection).
 * Solo corre contra la copia de pruebas; usa una segunda conexión para mirar lo confirmado.
 */
class FirebirdTransaccionesTest extends TestCase
{
    private const MARCA = 'PRUEBA_TRANSACCION';

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Solo contra una base *PRUEBAS*.');
        }

        try {
            DB::connection('firebird')->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        config(['database.connections.firebird_observador' => config('database.connections.firebird')]);
    }

    protected function tearDown(): void
    {
        // Si la copia de pruebas no existe, setUp() omitió la prueba y no hay nada que limpiar.
        if ($this->usaBaseDePruebas()) {
            try {
                DB::connection('firebird')->delete('DELETE FROM REGISTRO WHERE DETALLE = ?', [self::MARCA]);
                DB::purge('firebird_observador');
            } catch (Throwable) {
                // sin conexión: nada que limpiar
            }
        }

        parent::tearDown();
    }

    /** Cuenta filas confirmadas, vistas desde otra conexión. */
    private function confirmadas(): int
    {
        DB::purge('firebird_observador');

        return (int) DB::connection('firebird_observador')
            ->selectOne('SELECT COUNT(*) AS N FROM REGISTRO WHERE DETALLE = ?', [self::MARCA])->N;
    }

    private function insertar(): void
    {
        DB::connection('firebird')->insert(
            'INSERT INTO REGISTRO (NOREG, DETALLE, ULINK, MONTO) VALUES (GEN_ID(GENNROREG, 1), ?, ?, 0)',
            [self::MARCA, 'NO_EXISTE_PRUEBA']
        );
    }

    public function test_usa_la_conexion_propia(): void
    {
        $this->assertInstanceOf(FirebirdConnection::class, DB::connection('firebird'));
    }

    public function test_rollback_deshace_lo_grabado(): void
    {
        DB::connection('firebird')->select('SELECT 1 FROM RDB$DATABASE'); // consulta previa, como en una petición real

        try {
            DB::connection('firebird')->transaction(function () {
                $this->insertar();
                $this->assertSame(0, $this->confirmadas(), 'La fila se confirmó antes del commit.');
                throw new RuntimeException('fallo simulado');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $this->confirmadas(), 'rollBack() no deshizo el insert.');
        $this->assertTrue((bool) DB::connection('firebird')->getPdo()->getAttribute(PDO::ATTR_AUTOCOMMIT));
    }

    public function test_commit_confirma_y_restaura_autocommit(): void
    {
        DB::connection('firebird')->transaction(fn () => $this->insertar());

        $this->assertSame(1, $this->confirmadas());
        $this->assertTrue((bool) DB::connection('firebird')->getPdo()->getAttribute(PDO::ATTR_AUTOCOMMIT));

        // Después de la transacción se puede seguir leyendo y abrir otra.
        DB::connection('firebird')->select('SELECT 1 FROM RDB$DATABASE');
        DB::connection('firebird')->transaction(fn () => $this->insertar());
        $this->assertSame(2, $this->confirmadas());
    }

    public function test_transacciones_anidadas_con_savepoint(): void
    {
        DB::connection('firebird')->transaction(function () {
            $this->insertar();

            try {
                DB::connection('firebird')->transaction(function () {
                    $this->insertar();
                    throw new RuntimeException('fallo interno');
                });
            } catch (RuntimeException) {
            }
        });

        $this->assertSame(1, $this->confirmadas(), 'Solo debe quedar el insert externo.');
    }
}
