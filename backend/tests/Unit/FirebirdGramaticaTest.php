<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verifica el SQL que genera el query builder para Firebird (sin ejecutarlo).
 */
class FirebirdGramaticaTest extends TestCase
{
    public function test_limit_y_offset_usan_first_y_skip(): void
    {
        $sql = DB::connection('firebird')->table('ARTICULOS')
            ->select('CODIGO', 'NOMBRE')
            ->where('STOCK', '>', 0)
            ->limit(10)
            ->offset(20)
            ->toSql();

        $this->assertSame('select first 10 skip 20 "CODIGO", "NOMBRE" from "ARTICULOS" where "STOCK" > ?', $sql);
    }

    public function test_los_identificadores_se_envuelven_con_comillas_dobles(): void
    {
        $sql = DB::connection('firebird')->table('ARTICULOS')->orderBy('NOMBRE')->toSql();

        $this->assertSame('select * from "ARTICULOS" order by "NOMBRE" asc', $sql);
    }

    public function test_los_bindings_no_se_interpolan_en_el_sql(): void
    {
        $query = DB::connection('firebird')->table('ARTICULOS')->where('CODIGO', "X' OR 1=1 --");

        $this->assertStringNotContainsString('OR 1=1', $query->toSql());
        $this->assertSame(["X' OR 1=1 --"], $query->getBindings());
    }
}
