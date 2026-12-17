<?php

namespace Tests\Unit;

use App\Services\Almacen\LineasSalidaEntrada;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Requisitos b y d: las líneas de una entrada/salida deben ser iguales a las del legacy (docs/legacy/salidas.xlsx).
 * Clase pura: sin base de datos.
 */
class LineasSalidaEntradaTest extends TestCase
{
    use ComparaConExcel;

    private const MERMA = ['etiqueta' => 'Merma', 'cuenta' => '593109'];

    /** Producto del Excel: 2080100000005 "220 Energy 330ml", costo 1.2. */
    private const PRODUCTO = ['LINK' => '2080100000005', 'PRODUCTO' => '7401005914546', 'UNIDAD' => 'NIU', 'PC' => '1.200000'];

    private function lineas(string $sentido = LineasSalidaEntrada::SALIDA, string $cantidad = '4', array $producto = self::PRODUCTO, string $glosa = 'POR CONTEO EN PRODUCTOS', string $documento = '123456'): array
    {
        return LineasSalidaEntrada::construir(
            $sentido, self::MERMA, $glosa, $documento, $producto, $cantidad,
            dual: 642952, noregContrapartida: 642953, noregProducto: 642954,
            usuario: 'SYSDBA', fecha: Carbon::parse('2026-12-16'),
        );
    }

    /** Filas de salidas.xlsx (Merma de 4 NIU, Doc Nº123456). Las columnas que no aparecen están vacías en el Excel. */
    private const EXCEL = [
        [
            'NOREG' => 642953, 'FECHA' => '2026-12-16',
            'DETALLE' => 'Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 7401005914546;',
            'UNIDAD' => 'NIU', 'PRODUCTO' => '7401005914546', 'CALCULO' => 0, 'CANCELADO' => 0, 'TURNO' => 0,
            'TIPO_SESION' => 3, 'NICK' => 'SYSDBA', 'CODIGO_VENDEDOR' => 'SYSDBA', 'RESPONSABLE' => '',
            'ULINK' => '593109', 'DUAL' => 642952, 'CANTIDAD' => '4', 'PC' => '1.2', 'PV' => '1.2', 'MONTO' => '4.8', 'NUMOP' => '',
        ],
        [
            'NOREG' => 642954, 'FECHA' => '2026-12-16',
            'DETALLE' => 'Stock Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 74010059',
            'UNIDAD' => 'NIU', 'PRODUCTO' => '7401005914546', 'CALCULO' => 0, 'CANCELADO' => 0, 'TURNO' => 0,
            'TIPO_SESION' => 3, 'NICK' => 'SYSDBA', 'CODIGO_VENDEDOR' => 'SYSDBA', 'RESPONSABLE' => '',
            'ULINK' => '2080100000005', 'DUAL' => 642952, 'CANTIDAD' => '-4', 'PC' => '1.2', 'PV' => '1.2', 'MONTO' => '-4.8', 'NUMOP' => '',
        ],
    ];

    public function test_la_salida_por_merma_es_igual_a_salidas_xlsx(): void
    {
        [$contrapartida, $producto] = $this->lineas();

        $this->assertLineaIgual(self::EXCEL[0], $contrapartida);
        $this->assertLineaIgual(self::EXCEL[1], $producto);
    }

    public function test_no_inserta_columnas_computed_by(): void
    {
        foreach ($this->lineas() as $linea) {
            $this->assertArrayNotHasKey('FECHADETALLE', $linea);
            $this->assertArrayNotHasKey('UNIDADPRODUCTO', $linea);
        }
    }

    public function test_el_dual_es_propio_y_no_es_noreg_de_ninguna_linea(): void
    {
        [$contrapartida, $producto] = $this->lineas();

        $this->assertSame($contrapartida['DUAL'], $producto['DUAL']);
        $this->assertNotContains($contrapartida['DUAL'], [$contrapartida['NOREG'], $producto['NOREG']]);
        $this->assertLessThan($contrapartida['NOREG'], $contrapartida['DUAL'], 'El DUAL se pide antes que las líneas.');
    }

    public function test_la_entrada_invierte_los_signos(): void
    {
        [$contrapartida, $producto] = $this->lineas(LineasSalidaEntrada::ENTRADA);

        $this->assertNumero('-4', $contrapartida['CANTIDAD']);
        $this->assertNumero('-4.8', $contrapartida['MONTO']);
        $this->assertNumero('4', $producto['CANTIDAD']);
        $this->assertNumero('4.8', $producto['MONTO']);
        // Mismo detalle y cuentas que la salida.
        $this->assertSame(self::EXCEL[0]['DETALLE'], $contrapartida['DETALLE']);
        $this->assertSame('593109', $contrapartida['ULINK']);
        $this->assertSame('2080100000005', $producto['ULINK']);
    }

    public function test_salida_y_entrada_suman_cero_en_monto_y_cantidad(): void
    {
        foreach ([LineasSalidaEntrada::SALIDA, LineasSalidaEntrada::ENTRADA] as $sentido) {
            foreach (['1', '4', '2.5', '0.0001', '999999'] as $cantidad) {
                [$a, $b] = $this->lineas($sentido, $cantidad);

                $this->assertNumero('0', bcadd($a['MONTO'], $b['MONTO'], 6), "MONTO $sentido $cantidad");
                $this->assertNumero('0', bcadd($a['CANTIDAD'], $b['CANTIDAD'], 6), "CANTIDAD $sentido $cantidad");
            }
        }
    }

    public function test_monto_es_cantidad_por_costo(): void
    {
        [$contrapartida] = $this->lineas(cantidad: '2.5');

        $this->assertNumero('3', $contrapartida['MONTO']);
        $this->assertStringContainsString('; 2.5 NIU ', $contrapartida['DETALLE']);
    }

    public function test_el_detalle_se_corta_a_64_caracteres_contando_n_grado_como_uno(): void
    {
        [$contrapartida, $producto] = $this->lineas();

        // "Merma … 7401005914546;" mide 64: entra completo. Con "Stock " delante se corta.
        $this->assertSame(64, mb_strlen($contrapartida['DETALLE']));
        $this->assertSame(64, mb_strlen($producto['DETALLE']));
        $this->assertStringEndsWith('74010059', $producto['DETALLE']);

        [$larga] = $this->lineas(glosa: str_repeat('X', 100));
        $this->assertSame(64, mb_strlen($larga['DETALLE']));
        $this->assertStringStartsWith('Merma XXX', $larga['DETALLE']);
    }

    public function test_detalle_sin_glosa_deja_doble_espacio_como_el_legacy(): void
    {
        $this->assertSame(
            'Merma  Doc Nº9; 1 NIU 7401005914546;',
            LineasSalidaEntrada::detalle('Merma', '', '9', '1', self::PRODUCTO),
        );
    }

    public function test_sin_codigo_de_barras_usa_el_link_del_producto(): void
    {
        $producto = ['LINK' => '2080100000999', 'PRODUCTO' => null, 'UNIDAD' => 'KG', 'PC' => '2'];

        [$contrapartida, $lineaProducto] = $this->lineas(cantidad: '1', producto: $producto);

        $this->assertStringEndsWith('; 1 KG 2080100000999;', $contrapartida['DETALLE']);
        $this->assertNull($lineaProducto['PRODUCTO']);
        $this->assertSame('KG', $lineaProducto['UNIDAD']);
    }

    public function test_sentido_invalido_lanza_excepcion(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->lineas('traslado');
    }
}
