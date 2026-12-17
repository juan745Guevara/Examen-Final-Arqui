<?php

namespace Tests\Unit;

use App\Support\TipoSesion;
use PHPUnit\Framework\TestCase;

class TipoSesionTest extends TestCase
{
    public function test_codigos_simples(): void
    {
        $this->assertSame('Sistema', TipoSesion::etiqueta(0));
        $this->assertSame('Caja', TipoSesion::etiqueta(1));
        $this->assertSame('Venta', TipoSesion::etiqueta(2));
        $this->assertSame('Almacén', TipoSesion::etiqueta(3));
        $this->assertSame('Servicios inicial', TipoSesion::etiqueta(4));
        $this->assertSame('Liquidación', TipoSesion::etiqueta(5));
        $this->assertSame('Carga inicial', TipoSesion::etiqueta(7));
        $this->assertSame('Tipo 6', TipoSesion::etiqueta(6));
        $this->assertSame('', TipoSesion::etiqueta(null));
    }

    public function test_codigos_con_punto_de_venta(): void
    {
        $this->assertSame('Venta (punto de venta 0)', TipoSesion::etiqueta(20));
        $this->assertSame('Venta (punto de venta 1)', TipoSesion::etiqueta(21));
        $this->assertSame('Venta (punto de venta 6)', TipoSesion::etiqueta(26));
    }
}
