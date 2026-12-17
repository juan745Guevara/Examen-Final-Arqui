<?php

namespace Tests\Unit;

use App\Services\Almacen\BuscarProductos;
use PHPUnit\Framework\TestCase;

/**
 * Buscador (Buscador.jpg): el texto se divide en términos separados por ';'. Sin base de datos.
 */
class BuscarProductosTerminosTest extends TestCase
{
    public function test_divide_por_punto_y_coma_y_quita_espacios(): void
    {
        $this->assertSame(['ajinomen', 'Gallina'], BuscarProductos::terminos('ajinomen;Gallina'));
        $this->assertSame(['ajinomen', 'Gallina'], BuscarProductos::terminos('  ajinomen ;  Gallina  '));
    }

    public function test_un_solo_termino_conserva_los_espacios_internos(): void
    {
        $this->assertSame(['gallina picante'], BuscarProductos::terminos('gallina picante'));
    }

    public function test_quita_terminos_vacios_y_repetidos(): void
    {
        $this->assertSame(['a', 'b'], BuscarProductos::terminos(';a;;b; ;a;'));
        $this->assertSame([], BuscarProductos::terminos(''));
        $this->assertSame([], BuscarProductos::terminos(' ; ;; '));
    }

    public function test_limita_la_cantidad_de_terminos(): void
    {
        $texto = implode(';', array_map(fn ($i) => "t$i", range(1, 25)));

        $terminos = BuscarProductos::terminos($texto);

        $this->assertCount(BuscarProductos::MAX_TERMINOS, $terminos);
        $this->assertSame('t1', $terminos[0]);
    }

    public function test_conserva_codigos_de_barras(): void
    {
        $this->assertSame(['7754487002875'], BuscarProductos::terminos('7754487002875;'));
    }
}
