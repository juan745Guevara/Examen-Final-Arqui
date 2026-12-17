<?php

namespace Tests\Integration;

use App\Services\Almacen\ProductoAlmacen;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ProductoAlmacen: identifica el producto por LINK (texto) o NOREG (entero) y exige que sea
 * un producto de un almacén (ESPRODUCTO = 1 y ULINK = hija de 208). Contra la copia de pruebas.
 */
class ProductoAlmacenTest extends EscrituraTestCase
{
    private function bloquear(int|string $identificador, ?string $almacen = null): array
    {
        return ProductoAlmacen::bloquear(DB::connection('firebird'), $identificador, 'producto', $almacen);
    }

    private function assertRechaza(int|string $identificador, ?string $almacen = null, string $mensaje = 'no existe o no es un producto'): void
    {
        try {
            $this->bloquear($identificador, $almacen);
            $this->fail('Se aceptó '.var_export($identificador, true).' como producto.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('producto', $e->errors(), 'El error debe ir en el campo indicado.');
            $this->assertStringContainsString($mensaje, $e->errors()['producto'][0]);
        }
    }

    public function test_por_link_y_por_noreg_devuelve_el_mismo_producto(): void
    {
        $cuenta = $this->cuenta('2080100000053');

        $porLink = $this->bloquear('2080100000053');
        $porNoreg = $this->bloquear((int) $cuenta->NOREG);

        $this->assertSame((int) $cuenta->NOREG, (int) $porLink['NOREG']);
        $this->assertSame($porLink, $porNoreg);
        $this->assertSame('20801', trim($porLink['ULINK']));
    }

    public function test_el_tipo_del_valor_decide_si_es_link_o_noreg(): void
    {
        $cuenta = $this->cuenta('2080100000053');

        // El NOREG escrito como texto se busca como LINK, y no existe ningún LINK así.
        $this->assertRechaza((string) $cuenta->NOREG);
        $this->bloquear(' 2080100000053 '); // el LINK se limpia de espacios
    }

    public function test_rechaza_cuentas_contables_marcadas_como_producto(): void
    {
        // En el legacy 593109 (Mermas) y 3707 (Sobrante y faltante) tienen ESPRODUCTO = 1, pero no cuelgan de un almacén.
        foreach (['593109', '3707'] as $link) {
            $cuenta = $this->cuenta($link);
            $this->assertSame(1, (int) $cuenta->ESPRODUCTO, "$link ya no tiene ESPRODUCTO = 1 en la copia.");

            $this->assertRechaza($link);
            $this->assertRechaza((int) $cuenta->NOREG);
        }
    }

    public function test_rechaza_cuentas_que_no_son_producto_e_identificadores_imposibles(): void
    {
        $this->assertRechaza('5932');                 // Utilidades Empresa, ESPRODUCTO NULL
        $this->assertRechaza('20801');                // el almacén mismo
        $this->assertRechaza('9999999999999');        // no existe
        $this->assertRechaza(0);
        $this->assertRechaza(-5);
        $this->assertRechaza(2147483648);             // mayor que un INTEGER de Firebird
        $this->assertRechaza(str_repeat('9', 33));    // más largo que CUENTAS.LINK
        $this->assertRechaza('   ');
    }

    public function test_si_se_indica_almacen_el_producto_debe_ser_de_ese_almacen(): void
    {
        $this->bloquear('2080100000053', '20801');
        $this->bloquear('2080100000053', '');          // vacío = sin filtro

        $this->assertRechaza('2080100000053', '20802', 'no pertenece al almacén 20802');
    }
}
