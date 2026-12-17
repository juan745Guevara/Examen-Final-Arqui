<?php

namespace Tests\Unit;

use App\Models\Cuenta;
use App\Models\Registro;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Pruebas del modelo Cuenta sin acceso a la base (solo se compila el SQL).
 */
class CuentaModeloTest extends TestCase
{
    public function test_mapea_la_tabla_cuentas(): void
    {
        $cuenta = new Cuenta;

        $this->assertSame('CUENTAS', $cuenta->getTable());
        $this->assertSame('NOREG', $cuenta->getKeyName());
        $this->assertSame('firebird', $cuenta->getConnectionName());
        $this->assertFalse($cuenta->usesTimestamps());
    }

    public function test_relaciones_usan_link_y_ulink(): void
    {
        $cuenta = new Cuenta;

        $registros = $cuenta->registros();
        $this->assertInstanceOf(Registro::class, $registros->getRelated());
        $this->assertSame('REGISTRO.ULINK', $registros->getQualifiedForeignKeyName());
        $this->assertSame('LINK', $registros->getLocalKeyName());

        $this->assertSame('ULINK', $cuenta->padre()->getForeignKeyName());
        $this->assertSame('LINK', $cuenta->padre()->getOwnerKeyName());
        $this->assertSame('CUENTAS.ULINK', $cuenta->hijas()->getQualifiedForeignKeyName());
    }

    public function test_scope_buscar_usa_containing_y_codigos(): void
    {
        $query = Cuenta::query()->buscar('  piña ');

        $this->assertSame(
            'select * from "CUENTAS" where ("DETALLE" CONTAINING ? or "PRODUCTO" = ? or "LINK" = ? or "CODIGOS" CONTAINING ?)',
            $query->toSql()
        );
        $this->assertSame(['piña', 'piña', 'piña', 'piña'], $query->getBindings());
    }

    public function test_scope_buscar_no_compara_columnas_cortas_con_textos_largos(): void
    {
        // PRODUCTO es VARCHAR(18): compararlo con un texto más largo da "string right truncation" en Firebird 2.5.
        $texto = 'ALASKA MANGO 75ML DONOFRIO'; // 26 caracteres
        $query = Cuenta::query()->buscar($texto);

        $this->assertSame(
            'select * from "CUENTAS" where ("DETALLE" CONTAINING ? or "LINK" = ? or "CODIGOS" CONTAINING ?)',
            $query->toSql()
        );

        $muyLargo = str_repeat('x', 40);
        $this->assertSame(
            'select * from "CUENTAS" where ("DETALLE" CONTAINING ? or "CODIGOS" CONTAINING ?)',
            Cuenta::query()->buscar($muyLargo)->toSql()
        );
    }

    public function test_scope_buscar_vacio_no_filtra(): void
    {
        $this->assertSame('select * from "CUENTAS"', Cuenta::query()->buscar('   ')->toSql());
        $this->assertSame('select * from "CUENTAS"', Cuenta::query()->buscar(null)->toSql());
    }

    public function test_scope_tipo(): void
    {
        $this->assertSame('select * from "CUENTAS" where "ESPRODUCTO" = ?', Cuenta::query()->tipo('productos')->toSql());
        $this->assertSame(
            'select * from "CUENTAS" where ("ESPRODUCTO" is null or "ESPRODUCTO" = ?)',
            Cuenta::query()->tipo('cuentas')->toSql()
        );
        $this->assertSame('select * from "CUENTAS"', Cuenta::query()->tipo('todos')->toSql());
    }

    public function test_es_producto_y_stock_bajo(): void
    {
        $producto = new Cuenta(['ESPRODUCTO' => 1, 'CANTIDAD' => '3.000000', 'STOCKMINIMO' => '5.0000']);
        $this->assertTrue($producto->esProducto());
        $this->assertTrue($producto->stockBajo());

        $conStock = new Cuenta(['ESPRODUCTO' => 1, 'CANTIDAD' => '10.000000', 'STOCKMINIMO' => '5.0000']);
        $this->assertFalse($conStock->stockBajo());

        $sinMinimo = new Cuenta(['ESPRODUCTO' => 1, 'CANTIDAD' => '0.000000', 'STOCKMINIMO' => null]);
        $this->assertFalse($sinMinimo->stockBajo());

        $cuentaContable = new Cuenta(['ESPRODUCTO' => null, 'CANTIDAD' => '0', 'STOCKMINIMO' => '5']);
        $this->assertFalse($cuentaContable->esProducto());
        $this->assertFalse($cuentaContable->stockBajo());
    }

    public function test_los_modelos_son_de_solo_lectura(): void
    {
        // Por seguridad la prueba apunta a una base inexistente: si el bloqueo fallara, no se escribiría nada real.
        config(['database.connections.firebird.database' => 'C:/no-existe/prueba.fdb']);
        DB::purge('firebird');

        foreach ([new Cuenta(['DETALLE' => 'x']), new Registro(['DETALLE' => 'x'])] as $modelo) {
            try {
                $modelo->save();
                $this->fail(class_basename($modelo).' permitió grabar.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('solo lectura', $e->getMessage());
            }
        }

        $existente = (new Cuenta)->newFromBuilder(['NOREG' => 1, 'DETALLE' => 'x']);
        $this->expectException(LogicException::class);
        $existente->delete();
    }
}
