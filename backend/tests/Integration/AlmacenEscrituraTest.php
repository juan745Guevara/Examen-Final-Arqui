<?php

namespace Tests\Integration;

use App\Enums\TipoMovimiento;
use App\Models\Cuenta;
use App\Models\Registro;
use App\Services\Almacen\RegistrarMovimiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/**
 * Escritura real de movimientos de almacén, SOLO contra la copia STORE_PRUEBAS.FDB.
 * Cada prueba corre dentro de una transacción que se revierte al terminar.
 */
class AlmacenEscrituraTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Las pruebas de escritura solo corren contra una base *PRUEBAS*.');
        }

        try {
            DB::connection('firebird')->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        DB::connection('firebird')->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->usaBaseDePruebas() && DB::connection('firebird')->transactionLevel() > 0) {
            DB::connection('firebird')->rollBack(0);
        }

        parent::tearDown();
    }

    private function productoConStock(float $minimo = 2, array $excluir = []): Cuenta
    {
        $producto = Cuenta::query()
            ->tipo('productos')
            ->where('CANTIDAD', '>=', $minimo)
            ->where('PC', '>', 0)
            ->whereNotIn('NOREG', $excluir ?: [0])
            ->orderBy('NOREG')
            ->first();

        $this->assertNotNull($producto, 'No hay productos con stock en la copia de pruebas.');

        return $producto;
    }

    private function stock(Cuenta $producto): string
    {
        return (string) Cuenta::whereKey($producto->NOREG)->value('CANTIDAD');
    }

    private function registrar(TipoMovimiento $tipo, array $items): int
    {
        return app(RegistrarMovimiento::class)->ejecutar($tipo, $items, 'pruebas');
    }

    public function test_salida_descuenta_stock_y_graba_dos_lineas(): void
    {
        $producto = $this->productoConStock(2);
        $antes = $this->stock($producto);

        $dual = $this->registrar(TipoMovimiento::Salida, [['producto' => $producto->NOREG, 'cantidad' => '2']]);

        $this->assertSame(bcsub($antes, '2', 6), bcadd($this->stock($producto), '0', 6), 'El trigger no descontó el stock.');

        $lineas = Registro::where('DUAL', $dual)->orderBy('NOREG')->get();
        $this->assertCount(2, $lineas);
        $this->assertSame(config('inventario.cuenta_contrapartida'), $lineas[0]->ULINK);
        $this->assertSame($producto->LINK, $lineas[1]->ULINK);
        $this->assertStringStartsWith('Salidas  2 ', $lineas[0]->DETALLE);
        $this->assertStringStartsWith('Stock Salidas  2 ', $lineas[1]->DETALLE);
        $this->assertEqualsWithDelta(0, (float) $lineas->sum('MONTO'), 0.000001);
        $this->assertSame('PRUEBAS', $lineas[0]->NICK);

        foreach ($lineas as $linea) {
            $this->assertSame(3, (int) $linea->TIPO_SESION);
            $this->assertSame(0, (int) $linea->TIPOOPERACION);
            $this->assertSame(now()->toDateString(), $linea->FECHA->toDateString());
        }
    }

    public function test_sobrante_aumenta_stock(): void
    {
        $producto = $this->productoConStock(0);
        $antes = $this->stock($producto);

        $this->registrar(TipoMovimiento::Sobrante, [['producto' => $producto->NOREG, 'cantidad' => '3.5']]);

        $this->assertSame(bcadd($antes, '3.5', 6), bcadd($this->stock($producto), '0', 6));
    }

    public function test_salida_sin_stock_suficiente_no_graba_nada(): void
    {
        $primero = $this->productoConStock(1);
        $segundo = $this->productoConStock(1, [$primero->NOREG]);
        $stockPrimero = $this->stock($primero);
        $ultimo = Registro::max('NOREG');

        try {
            $this->registrar(TipoMovimiento::Salida, [
                ['producto' => $primero->NOREG, 'cantidad' => '1'],
                ['producto' => $segundo->NOREG, 'cantidad' => bcadd($this->stock($segundo), '1', 6)],
            ]);
            $this->fail('Debió rechazar la salida por stock insuficiente.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.1.cantidad', $e->errors());
        }

        $this->assertSame($ultimo, Registro::max('NOREG'), 'Se grabaron líneas pese al error.');
        $this->assertSame($stockPrimero, $this->stock($primero), 'El primer producto no debió cambiar.');
    }

    public function test_varios_productos_y_repetidos_se_agrupan(): void
    {
        $a = $this->productoConStock(5);
        $b = $this->productoConStock(5, [$a->NOREG]);
        $stockA = $this->stock($a);

        $dual = $this->registrar(TipoMovimiento::Salida, [
            ['producto' => $a->NOREG, 'cantidad' => '1'],
            ['producto' => $b->NOREG, 'cantidad' => '1'],
            ['producto' => $a->NOREG, 'cantidad' => '2'],
        ]);

        $this->assertSame(4, Registro::where('DUAL', $dual)->count(), 'Dos productos = dos pares de líneas.');
        $this->assertSame(bcsub($stockA, '3', 6), bcadd($this->stock($a), '0', 6));
    }

    public function test_rechaza_cuentas_que_no_son_productos(): void
    {
        $contrapartida = Cuenta::where('LINK', config('inventario.cuenta_contrapartida'))->first();

        $this->expectException(ValidationException::class);
        $this->registrar(TipoMovimiento::Sobrante, [['producto' => $contrapartida->NOREG, 'cantidad' => '1']]);
    }

    public function test_formulario_completo_por_http(): void
    {
        $producto = $this->productoConStock(1);

        $respuesta = $this->post('/almacen', [
            'tipo' => 'salida',
            'usuario' => 'pruebas',
            'items' => [['producto' => $producto->NOREG, 'cantidad' => '1']],
        ]);

        $respuesta->assertRedirect()->assertSessionHas('exito');

        $this->followRedirects($respuesta)
            ->assertOk()
            ->assertSee('Movimiento de almacén registrado')
            ->assertSee('Almacén')
            ->assertSee('Líneas de la operación');

        $this->assertSame('PRUEBAS', session('almacen.usuario'));
    }

    public function test_busqueda_de_productos_json(): void
    {
        $producto = $this->productoConStock(1);

        $this->getJson('/almacen/productos?q='.urlencode($producto->DETALLE))
            ->assertOk()
            ->assertJsonFragment(['noreg' => $producto->NOREG]);
    }
}
