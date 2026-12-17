<?php

namespace Tests\Unit;

use App\Enums\TipoMovimiento;
use App\Services\Almacen\LineasMovimiento;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Las líneas generadas deben ser idénticas a las que graba el sistema actual.
 * Los valores esperados están copiados de REGISTRO (NOREG 635712/635713 y 635715/635716).
 */
class LineasMovimientoTest extends TestCase
{
    private const CONFIG = [
        'cuenta_contrapartida' => '5932',
        'tipo_sesion' => 3,
        'turno' => -1,
        'tipo_operacion' => 0,
    ];

    public function test_salida_igual_al_sistema_actual(): void
    {
        [$contra, $producto] = LineasMovimiento::construir(
            TipoMovimiento::Salida,
            ['LINK' => '2080100002907', 'PRODUCTO' => '7753480000130', 'UNIDAD' => 'NIU', 'PC' => '1.233000'],
            '5', 635711, 635712, 635713, 'gina.katherine', Carbon::parse('2026-11-27'), self::CONFIG,
        );

        $this->assertSame('Salidas  5 NIU 7753480000130;', $contra['DETALLE']);
        $this->assertSame('5932', $contra['ULINK']);
        $this->assertSame('5.000000', $contra['CANTIDAD']);
        $this->assertSame('6.165000', $contra['MONTO']);
        $this->assertSame(635712, $contra['NOREG']);

        $this->assertSame('Stock Salidas  5 NIU 7753480000130;', $producto['DETALLE']);
        $this->assertSame('2080100002907', $producto['ULINK']);
        $this->assertSame('-5.000000', $producto['CANTIDAD']);
        $this->assertSame('-6.165000', $producto['MONTO']);
        $this->assertSame(635713, $producto['NOREG']);

        // Columnas COMPUTED BY: no se deben enviar (Firebird da "attempted update of read-only column").
        $this->assertArrayNotHasKey('FECHADETALLE', $producto);
        $this->assertArrayNotHasKey('UNIDADPRODUCTO', $producto);
        $this->assertArrayNotHasKey('FECHADETALLE', $contra);
        $this->assertArrayNotHasKey('UNIDADPRODUCTO', $contra);
        $this->assertSame('2026-11-27', $producto['FECHA']);
        $this->assertSame('1.233000', $producto['PC']);
        $this->assertSame('1.233000', $producto['PV']);
    }

    public function test_sobrante_igual_al_sistema_actual(): void
    {
        [$contra, $producto] = LineasMovimiento::construir(
            TipoMovimiento::Sobrante,
            ['LINK' => '2080100002904', 'PRODUCTO' => '7753480000161', 'UNIDAD' => 'NIU', 'PC' => '1.316000'],
            '5', 635714, 635715, 635716, 'GINA.KATHERINE', Carbon::parse('2026-11-27'), self::CONFIG,
        );

        $this->assertSame('Sobrantes  5 NIU 7753480000161;', $contra['DETALLE']);
        $this->assertSame('-5.000000', $contra['CANTIDAD']);
        $this->assertSame('-6.580000', $contra['MONTO']);

        $this->assertSame('Stock Sobrantes  -5.00 NIU 7753480000161;', $producto['DETALLE']);
        $this->assertSame('5.000000', $producto['CANTIDAD']);
        $this->assertSame('6.580000', $producto['MONTO']);
    }

    public function test_valores_fijos_y_campos_comunes(): void
    {
        $lineas = LineasMovimiento::construir(
            TipoMovimiento::Salida,
            ['LINK' => '2080100000004', 'PRODUCTO' => '02447400586', 'UNIDAD' => 'NIU', 'PC' => '2'],
            '1', 10, 11, 12, 'ALMACEN', Carbon::parse('2026-12-05'), self::CONFIG,
        );

        foreach ($lineas as $linea) {
            $this->assertSame(3, $linea['TIPO_SESION']);
            $this->assertSame(0, $linea['TIPOOPERACION']);
            $this->assertSame(-1, $linea['TURNO']);
            $this->assertSame(0, $linea['CANCELADO']);
            $this->assertSame(0, $linea['CALCULO']);
            $this->assertSame(10, $linea['DUAL']);
            $this->assertSame('2026-12-05', $linea['FECHA']);
            $this->assertSame('ALMACEN', $linea['NICK']);
            $this->assertSame('ALMACEN', $linea['CODIGO_VENDEDOR']);
            $this->assertSame('02447400586', $linea['PRODUCTO']);
        }
    }

    public function test_las_dos_lineas_suman_cero(): void
    {
        foreach (TipoMovimiento::cases() as $tipo) {
            [$a, $b] = LineasMovimiento::construir(
                $tipo, ['LINK' => 'X', 'PRODUCTO' => 'Y', 'UNIDAD' => 'KGM', 'PC' => '3.333333'],
                '2.5', 1, 2, 3, 'U', Carbon::parse('2026-12-05'), self::CONFIG,
            );

            $this->assertSame('0.000000', bcadd($a['MONTO'], $b['MONTO'], 6));
            $this->assertSame('0.000000', bcadd($a['CANTIDAD'], $b['CANTIDAD'], 6));
            $this->assertSame('8.333332', ltrim($b['MONTO'], '-'));
        }
    }

    public function test_cantidad_decimal_en_el_detalle(): void
    {
        [$contra, $producto] = LineasMovimiento::construir(
            TipoMovimiento::Sobrante, ['LINK' => 'L', 'PRODUCTO' => 'P', 'UNIDAD' => 'KGM', 'PC' => '1'],
            '2.5', 1, 2, 3, 'U', Carbon::parse('2026-12-05'), self::CONFIG,
        );

        $this->assertSame('Sobrantes  2.5 KGM P;', $contra['DETALLE']);
        $this->assertSame('Stock Sobrantes  -2.50 KGM P;', $producto['DETALLE']);
    }

    public function test_producto_sin_codigo_usa_link_y_recorta_textos(): void
    {
        [, $producto] = LineasMovimiento::construir(
            TipoMovimiento::Salida, ['LINK' => '2080100000999', 'PRODUCTO' => null, 'UNIDAD' => 'NIU', 'PC' => null],
            '1', 1, 2, 3, str_repeat('U', 40), Carbon::parse('2026-12-05'), self::CONFIG,
        );

        $this->assertSame('Stock Salidas  1 NIU 2080100000999;', $producto['DETALLE']);
        $this->assertNull($producto['PRODUCTO']);
        $this->assertSame('0.000000', $producto['MONTO']);
        $this->assertSame(32, mb_strlen($producto['NICK']));
        $this->assertSame(36, mb_strlen($producto['CODIGO_VENDEDOR']));
    }

    public function test_texto_de_cantidad(): void
    {
        $this->assertSame('5', LineasMovimiento::texto('5'));
        $this->assertSame('10', LineasMovimiento::texto('10.000000'));
        $this->assertSame('0.25', LineasMovimiento::texto('0.25'));
        $this->assertSame('0', LineasMovimiento::texto('0'));
    }
}
