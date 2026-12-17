<?php

namespace Tests\Feature;

use App\Services\Almacen\AjustarStock;
use Tests\TestCase;

/**
 * Validación de la pantalla de ajuste. El servicio se simula: nada se graba.
 */
class AjusteStockValidacionTest extends TestCase
{
    public function test_la_pantalla_se_muestra(): void
    {
        $this->get('/ajuste-stock')
            ->assertOk()
            ->assertSee('Ajuste de stock')
            ->assertSee('Registrar')
            ->assertSee('csrf-token', false);
    }

    public function test_requiere_sesion(): void
    {
        $this->app['auth']->logout();

        $this->get('/ajuste-stock')->assertRedirect('/login');
        $this->postJson('/ajuste-stock', ['producto' => 1, 'stock' => 1])->assertUnauthorized();
    }

    public function test_busqueda_requiere_texto(): void
    {
        $this->getJson('/ajuste-stock/productos')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_valida_producto_y_stock(): void
    {
        $this->mock(AjustarStock::class)->shouldNotReceive('ejecutar');

        $this->postJson('/ajuste-stock', [])->assertUnprocessable()->assertJsonValidationErrors(['producto', 'stock']);
        $this->postJson('/ajuste-stock', ['producto' => 5, 'stock' => -1])->assertJsonValidationErrors('stock');
        $this->postJson('/ajuste-stock', ['producto' => 5, 'stock' => 'abc'])->assertJsonValidationErrors('stock');
        $this->postJson('/ajuste-stock', ['producto' => 5, 'stock' => '1.12345'])->assertJsonValidationErrors('stock');
    }

    public function test_registra_con_el_usuario_de_la_sesion(): void
    {
        $this->mock(AjustarStock::class)
            ->shouldReceive('ejecutar')->once()->with(5, '4', 'PRUEBAS')
            ->andReturn([
                'dual' => 900, 'noregs' => [900, 901], 'tipo' => 'salida', 'diferencia' => '-6.000000',
                'stock_anterior' => '10.000000', 'stock_nuevo' => '4.000000',
            ]);

        $this->postJson('/ajuste-stock', ['producto' => 5, 'stock' => '4'])
            ->assertCreated()
            ->assertJsonPath('dual', 900)
            ->assertJsonPath('stock_nuevo', '4.000000')
            ->assertJsonPath('url', route('registros.show', 900));
    }
}
