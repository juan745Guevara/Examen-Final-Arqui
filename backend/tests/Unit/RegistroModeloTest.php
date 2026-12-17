<?php

namespace Tests\Unit;

use App\Models\Cuenta;
use App\Models\Registro;
use Tests\TestCase;

class RegistroModeloTest extends TestCase
{
    public function test_mapea_la_tabla_registro(): void
    {
        $registro = new Registro;

        $this->assertSame('REGISTRO', $registro->getTable());
        $this->assertSame('NOREG', $registro->getKeyName());
        $this->assertSame('firebird', $registro->getConnectionName());
    }

    public function test_relacion_con_cuenta_y_operacion(): void
    {
        $registro = new Registro;

        $this->assertInstanceOf(Cuenta::class, $registro->cuenta()->getRelated());
        $this->assertSame('ULINK', $registro->cuenta()->getForeignKeyName());
        $this->assertSame('LINK', $registro->cuenta()->getOwnerKeyName());
        $this->assertSame('REGISTRO.DUAL', $registro->operacion()->getQualifiedForeignKeyName());
    }

    public function test_filtros_combinados(): void
    {
        $query = Registro::query()
            ->entreFechas('2026-11-01', '2026-11-30')
            ->documento(' F171-10 ')
            ->buscar('compra')
            ->recientes()
            ->limit(51);

        $this->assertSame(
            'select first 51 * from "REGISTRO" where "FECHA" >= ? and "FECHA" <= ? and "NUMOP" = ? and "DETALLE" CONTAINING ? order by "FECHA" desc, "NOREG" desc',
            $query->toSql()
        );
        $this->assertSame(['2026-11-01', '2026-11-30', 'F171-10', 'compra'], $query->getBindings());
    }

    public function test_filtro_tipo_sesion_incluye_puntos_de_venta(): void
    {
        $query = Registro::query()->tipoSesion(2);
        $this->assertSame('select * from "REGISTRO" where ("TIPO_SESION" = ? or "TIPO_SESION" between ? and ?)', $query->toSql());
        $this->assertSame([2, 20, 29], $query->getBindings());

        $this->assertSame('select * from "REGISTRO" where "TIPO_SESION" = ?', Registro::query()->tipoSesion(0)->toSql());
        $this->assertSame('select * from "REGISTRO" where "TIPO_SESION" = ?', Registro::query()->tipoSesion(21)->toSql());
        $this->assertSame('select * from "REGISTRO"', Registro::query()->tipoSesion(null)->toSql());
    }

    public function test_filtros_vacios_no_agregan_condiciones(): void
    {
        $sql = Registro::query()->entreFechas(null, null)->documento('')->buscar(null)->toSql();

        $this->assertSame('select * from "REGISTRO"', $sql);
    }
}
