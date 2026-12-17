<?php

namespace Tests\Unit;

use App\Services\EstadoBaseDatos;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EstadoBaseDatosTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function servicioCon(ConnectionInterface $conexion): EstadoBaseDatos
    {
        $resolver = Mockery::mock(ConnectionResolverInterface::class);
        $resolver->shouldReceive('connection')->with('firebird')->andReturn($conexion);

        return new EstadoBaseDatos($resolver);
    }

    public function test_reporta_conectado_con_los_datos_del_servidor(): void
    {
        $conexion = Mockery::mock(ConnectionInterface::class);
        $conexion->shouldReceive('selectOne')->once()->andReturn((object) [
            'FECHA' => '2026-12-05 10:00:00',
            'CHARSET' => 'WIN1252',
            'BASE' => 'C:\\ECORSASOFT\\STORE.FDB',
            'ODS_MAJOR' => 11,
            'ODS_MINOR' => 2,
        ]);

        $estado = $this->servicioCon($conexion)->verificar();

        $this->assertTrue($estado['conectado']);
        $this->assertSame('WIN1252', $estado['charset']);
        $this->assertSame('11.2', $estado['ods']);
        $this->assertSame('C:\\ECORSASOFT\\STORE.FDB', $estado['base']);
        $this->assertNull($estado['error']);
    }

    public function test_reporta_desconectado_si_la_consulta_falla(): void
    {
        $conexion = Mockery::mock(ConnectionInterface::class);
        $conexion->shouldReceive('selectOne')->andThrow(new RuntimeException('Your user name and password are not defined'));

        $estado = $this->servicioCon($conexion)->verificar();

        $this->assertFalse($estado['conectado']);
        $this->assertSame('firebird', $estado['conexion']);
        $this->assertStringContainsString('password', $estado['error']);
        $this->assertNull($estado['ods']);
    }
}
