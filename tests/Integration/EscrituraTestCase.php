<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * Base de las pruebas que escriben, SOLO contra la copia STORE_PRUEBAS.FDB.
 * Cada prueba corre dentro de una transacción que se revierte al terminar: la copia queda igual.
 */
abstract class EscrituraTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Las pruebas de escritura solo corren contra una base *PRUEBAS*.');
        }

        try {
            DB::connection('firebird')->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        DB::connection('firebird')->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->usaBaseDePruebas() && DB::connection('firebird')->transactionLevel() > 0) {
            DB::connection('firebird')->rollBack(0);
        }

        parent::tearDown();
    }

    /** Fila de CUENTAS por LINK; omite la prueba si no existe en la copia. */
    protected function cuenta(string $link): object
    {
        $fila = DB::connection('firebird')->table('CUENTAS')->where('LINK', $link)->first();

        if ($fila === null) {
            $this->markTestSkipped("La cuenta $link no existe en la copia de pruebas.");
        }

        return $fila;
    }

    protected function stock(string $link): string
    {
        return bcadd((string) DB::connection('firebird')->table('CUENTAS')->where('LINK', $link)->value('CANTIDAD'), '0', 6);
    }

    /** Líneas de REGISTRO de un DUAL, en orden de NOREG, como arreglos. */
    protected function lineas(int $dual): array
    {
        return DB::connection('firebird')->table('REGISTRO')
            ->where('DUAL', $dual)->orderBy('NOREG')->get()
            ->map(fn ($fila) => (array) $fila)->all();
    }

    protected function sumaCantidad(string $link): string
    {
        return bcadd((string) DB::connection('firebird')->table('REGISTRO')->where('ULINK', $link)->sum('CANTIDAD'), '0', 6);
    }

    protected function filasDe(string $link): int
    {
        return DB::connection('firebird')->table('REGISTRO')->where('ULINK', $link)->count();
    }

    protected function sumaMonto(int $dual): string
    {
        return bcadd((string) DB::connection('firebird')->table('REGISTRO')->where('DUAL', $dual)->sum('MONTO'), '0', 6);
    }

    /**
     * Compara una fila grabada con su fila del Excel del legacy en todas las columnas del Excel,
     * salvo las que cambian en cada operación (NOREG, DUAL, fecha, usuario).
     *
     * @param  list<string>  $excluir
     */
    protected function assertFilaIgualAlExcel(array $excel, array $fila, array $excluir, string $contexto): void
    {
        foreach ($excel as $columna => $esperado) {
            if (in_array($columna, $excluir, true)) {
                continue;
            }

            $this->assertArrayHasKey($columna, $fila, "$contexto: REGISTRO no tiene la columna $columna.");
            $real = $fila[$columna] === null ? '' : trim((string) $fila[$columna]);

            if ($esperado !== '' && is_numeric($esperado) && is_numeric($real)) {
                $this->assertSame(0, bccomp($esperado, $real, 6), "$contexto, $columna: Excel $esperado, web $real.");
            } else {
                $this->assertSame($esperado, $real, "$contexto, $columna: Excel '$esperado', web '$real'.");
            }
        }
    }
}
