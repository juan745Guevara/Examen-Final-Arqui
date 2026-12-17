<?php

namespace Tests\Unit;

use App\Enums\TipoMovimiento;
use App\Services\Almacen\AjustarStock;
use App\Services\Almacen\LineasMovimiento;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class AjustarStockTest extends TestCase
{
    public function test_contado_mayor_es_sobrante(): void
    {
        [$tipo, $cantidad, $diferencia] = AjustarStock::calcular('10', '14');

        $this->assertSame(TipoMovimiento::Sobrante, $tipo);
        $this->assertSame('4.000000', $cantidad);
        $this->assertSame('4.000000', $diferencia);
    }

    public function test_contado_menor_es_salida_con_cantidad_positiva(): void
    {
        [$tipo, $cantidad, $diferencia] = AjustarStock::calcular('10.5', '4');

        $this->assertSame(TipoMovimiento::Salida, $tipo);
        $this->assertSame('6.500000', $cantidad);
        $this->assertSame('-6.500000', $diferencia);
    }

    public function test_sin_diferencia_no_hay_tipo(): void
    {
        $this->assertNull(AjustarStock::calcular('7.000000', '7')[0]);
    }

    public function test_lineas_contra_3707_suman_cero_y_dual_es_primer_noreg(): void
    {
        $producto = ['LINK' => '2080100001', 'DETALLE' => 'CHOCOLATE', 'PRODUCTO' => '775001', 'UNIDAD' => 'NIU', 'PC' => '2.5'];
        $config = ['cuenta_contrapartida' => '3707', 'tipo_sesion' => 3, 'turno' => -1, 'tipo_operacion' => 0];

        foreach ([TipoMovimiento::Sobrante, TipoMovimiento::Salida] as $tipo) {
            $lineas = LineasMovimiento::construir($tipo, $producto, '4', 100, 100, 101, 'PRUEBAS', Carbon::create(2026, 12, 5), $config);

            $this->assertSame('3707', $lineas[0]['ULINK']);
            $this->assertSame(100, $lineas[0]['NOREG']);
            $this->assertSame(100, $lineas[0]['DUAL']);
            $this->assertSame(100, $lineas[1]['DUAL']);
            $this->assertSame(3, $lineas[0]['TIPO_SESION']);
            $this->assertSame(0, $lineas[1]['TIPOOPERACION']);
            $this->assertSame(0, bccomp(bcadd($lineas[0]['MONTO'], $lineas[1]['MONTO'], 6), '0', 6));
        }
    }
}
