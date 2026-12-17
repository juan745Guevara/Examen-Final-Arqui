<?php

namespace Tests\Feature;

use App\Services\Almacen\AjustarStock;
use App\Services\Almacen\RegistrarMovimiento;
use App\Services\Almacen\RegistrarSalidaEntrada;
use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Concurrencia: si Firebird responde con un conflicto de bloqueo (otro usuario está grabando el mismo producto),
 * las API responden 409 con un mensaje para reintentar; cualquier otro error de base no se oculta.
 * Se simula el error del servicio: no se necesita una segunda sesión ni la base.
 *
 * Nota: con pdo_firebird las transacciones esperan el bloqueo sin límite (modo WAIT), así que en la práctica
 * el 409 aparece por "deadlock" (dos documentos que bloquean los mismos productos en orden inverso). Ver docs/PRUEBAS.md.
 */
class BloqueoConcurrenteTest extends TestCase
{
    /** Errores reales de Firebird que indican un conflicto entre transacciones. */
    public static function conflictos(): array
    {
        return [
            'deadlock' => ['SQLSTATE[40001]: deadlock; update conflicts with concurrent update; concurrent transaction number is 4711'],
            'lock conflict' => ['SQLSTATE[HY000]: lock conflict on no wait transaction; deadlock'],
            'update conflicts' => ['SQLSTATE[40001]: Serialization failure: update conflicts with concurrent update'],
        ];
    }

    private static function errorDeFirebird(string $mensaje): QueryException
    {
        return new QueryException('firebird', 'SELECT ... FROM CUENTAS WHERE NOREG = ? WITH LOCK', [1363], new PDOException($mensaje));
    }

    private function servicioQueFalla(string $clase, string $mensaje): void
    {
        $this->mock($clase)->shouldReceive('ejecutar')->andThrow(self::errorDeFirebird($mensaje));
    }

    private function movimiento(): array
    {
        return ['sentido' => 'salida', 'tipo' => 'merma', 'documento' => '1', 'items' => [['producto' => 1363, 'cantidad' => 1]]];
    }

    private function traslado(): array
    {
        return ['origen' => 1363, 'destino' => 1364, 'cantidad_origen' => 1, 'cantidad_destino' => 1];
    }

    #[DataProvider('conflictos')]
    public function test_entradas_y_salidas_responden_409_si_el_producto_esta_bloqueado(string $mensaje): void
    {
        $this->servicioQueFalla(RegistrarSalidaEntrada::class, $mensaje);

        $this->postJson('/movimientos', $this->movimiento())
            ->assertStatus(409)
            ->assertExactJson(['message' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.']);
    }

    #[DataProvider('conflictos')]
    public function test_traslados_responden_409_si_el_producto_esta_bloqueado(string $mensaje): void
    {
        $this->servicioQueFalla(RegistrarTraslado::class, $mensaje);

        $this->postJson('/traslados', $this->traslado())
            ->assertStatus(409)
            ->assertJsonPath('message', 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.');
    }

    public function test_ajuste_de_stock_responde_409_si_el_producto_esta_bloqueado(): void
    {
        $this->servicioQueFalla(AjustarStock::class, self::conflictos()['deadlock'][0]);

        $this->postJson('/ajuste-stock', ['producto' => 1363, 'stock' => 5])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Otro usuario está modificando este producto. Vuelve a intentarlo.');
    }

    public function test_almacen_vuelve_al_formulario_con_el_aviso_si_el_producto_esta_bloqueado(): void
    {
        $this->servicioQueFalla(RegistrarMovimiento::class, self::conflictos()['deadlock'][0]);

        $this->from('/almacen/nuevo')
            ->post('/almacen', ['tipo' => 'salida', 'usuario' => 'PRUEBAS', 'items' => [['producto' => 1363, 'cantidad' => 1]]])
            ->assertRedirect('/almacen/nuevo')
            ->assertSessionHasErrors(['items' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.']);
    }

    public function test_otros_errores_de_base_no_se_disfrazan_de_409(): void
    {
        $this->withoutExceptionHandling();
        $this->servicioQueFalla(RegistrarSalidaEntrada::class, 'SQLSTATE[HY000]: Unable to complete network request to host "localhost"');

        $this->expectException(QueryException::class);
        $this->postJson('/movimientos', $this->movimiento());
    }

    public function test_otros_errores_de_base_responden_500_sin_mensaje_de_reintento(): void
    {
        $this->servicioQueFalla(RegistrarTraslado::class, 'SQLSTATE[42S22]: Column unknown: PU_OR');

        $respuesta = $this->postJson('/traslados', $this->traslado())->assertStatus(500);

        $this->assertStringNotContainsString('Vuelve a intentarlo', $respuesta->getContent());
    }
}
