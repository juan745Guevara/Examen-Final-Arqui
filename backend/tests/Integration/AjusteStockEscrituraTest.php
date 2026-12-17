<?php

namespace Tests\Integration;

use App\Models\Cuenta;
use App\Services\Almacen\AjustarStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/**
 * Ajuste de stock real, SOLO contra la copia STORE_PRUEBAS.FDB; cada prueba se revierte.
 */
class AjusteStockEscrituraTest extends TestCase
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

    private function producto(): Cuenta
    {
        $producto = Cuenta::query()
            ->where('ULINK', '20801')->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->where('CANTIDAD', '>=', 3)->where('PC', '>', 0)
            ->orderBy('NOREG')->first();

        $this->assertNotNull($producto, 'No hay productos de 20801 con stock en la copia de pruebas.');

        return $producto;
    }

    private function stock(int $noreg): float
    {
        return (float) Cuenta::whereKey($noreg)->value('CANTIDAD');
    }

    private function verificarAsiento(array $r): void
    {
        $lineas = DB::connection('firebird')->table('REGISTRO')->where('DUAL', $r['dual'])->orderBy('NOREG')->get();

        $this->assertCount(2, $lineas);
        $this->assertSame($r['dual'], (int) $lineas[0]->NOREG, 'DUAL debe ser el primer NOREG generado.');
        $this->assertSame('3707', trim($lineas[0]->ULINK));
        $this->assertEqualsWithDelta(0, (float) $lineas->sum(fn ($l) => (float) $l->MONTO), 0.000001);
        $this->assertSame([3, 3], $lineas->map(fn ($l) => (int) $l->TIPO_SESION)->all());
        $this->assertSame([0, 0], $lineas->map(fn ($l) => (int) $l->TIPOOPERACION)->all());
    }

    public function test_salida_deja_el_stock_contado(): void
    {
        $p = $this->producto();
        $contado = $this->stock($p->NOREG) - 2;

        $r = app(AjustarStock::class)->ejecutar($p->NOREG, (string) $contado, 'PRUEBAS');

        $this->assertSame('salida', $r['tipo']);
        $this->assertEqualsWithDelta($contado, $this->stock($p->NOREG), 0.0001);
        $this->verificarAsiento($r);
    }

    public function test_sobrante_deja_el_stock_contado(): void
    {
        $p = $this->producto();
        $contado = $this->stock($p->NOREG) + 3;

        $r = app(AjustarStock::class)->ejecutar($p->NOREG, (string) $contado, 'PRUEBAS');

        $this->assertSame('sobrante', $r['tipo']);
        $this->assertEqualsWithDelta($contado, $this->stock($p->NOREG), 0.0001);
        $this->verificarAsiento($r);
    }

    public function test_sin_diferencia_no_graba(): void
    {
        $p = $this->producto();
        $max = DB::connection('firebird')->table('REGISTRO')->max('NOREG');

        try {
            app(AjustarStock::class)->ejecutar($p->NOREG, (string) $this->stock($p->NOREG), 'PRUEBAS');
            $this->fail('Debió rechazar un ajuste sin diferencia.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        $this->assertSame($max, DB::connection('firebird')->table('REGISTRO')->max('NOREG'));
    }

    public function test_rechaza_cuentas_fuera_de_20801(): void
    {
        $otra = Cuenta::query()->where('ULINK', '<>', '20801')->orderBy('NOREG')->value('NOREG');

        $this->expectException(ValidationException::class);
        app(AjustarStock::class)->ejecutar((int) $otra, '1', 'PRUEBAS');
    }

    public function test_busqueda_json_solo_devuelve_productos_de_20801(): void
    {
        $p = $this->producto();

        $this->getJson('/ajuste-stock/productos?q='.urlencode(trim($p->DETALLE)))
            ->assertOk()
            ->assertJsonFragment(['noreg' => $p->NOREG]);

        $this->getJson('/ajuste-stock/productos?q='.urlencode('Sobrante y faltante'))
            ->assertOk()->assertJsonMissing(['producto' => '3707']);
    }
}
