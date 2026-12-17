<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Requisitos b y c: validación de POST /movimientos, POST /traslados y GET /productos/buscar.
 * Todo se rechaza con 422 antes de llegar a la base de datos.
 */
class MovimientosTrasladosValidacionTest extends TestCase
{
    private function movimiento(array $cambios = []): array
    {
        return array_replace([
            'sentido' => 'salida',
            'tipo' => 'merma',
            'glosa' => 'POR CONTEO EN PRODUCTOS',
            'documento' => '123456',
            'items' => [['producto' => 1363, 'cantidad' => 1]],
        ], $cambios);
    }

    private function traslado(array $cambios = []): array
    {
        return array_replace([
            'origen' => 1363,
            'destino' => 1364,
            'cantidad_origen' => 1,
            'cantidad_destino' => 1,
        ], $cambios);
    }

    public function test_tipos_de_movimiento_para_el_combo(): void
    {
        $this->getJson('/movimientos/tipos')
            ->assertOk()
            ->assertJsonPath('sentidos', ['salida', 'entrada'])
            ->assertJsonFragment(['clave' => 'merma', 'etiqueta' => 'Merma', 'cuenta' => '593109']);
    }

    public function test_movimiento_exige_los_campos_obligatorios(): void
    {
        $this->postJson('/movimientos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sentido', 'tipo', 'documento', 'items']);
    }

    public function test_movimiento_rechaza_sentido_y_tipo_inexistentes(): void
    {
        $this->postJson('/movimientos', $this->movimiento(['sentido' => 'traslado', 'tipo' => 'robo']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sentido', 'tipo']);
    }

    public function test_movimiento_valida_el_numero_de_documento(): void
    {
        foreach (['12 34', '<script>', "1'; DROP", str_repeat('9', 21)] as $documento) {
            $this->postJson('/movimientos', $this->movimiento(['documento' => $documento]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('documento');
        }
    }

    public function test_movimiento_acepta_documentos_con_guion_y_barra(): void
    {
        // Solo se valida el formato: el resto del pedido es inválido para no grabar nada.
        $this->postJson('/movimientos', $this->movimiento(['documento' => 'F001-123/2026', 'items' => []]))
            ->assertUnprocessable()
            ->assertJsonMissingValidationErrors('documento');
    }

    public function test_movimiento_rechaza_glosa_de_mas_de_64_caracteres(): void
    {
        $this->postJson('/movimientos', $this->movimiento(['glosa' => str_repeat('x', 65)]))
            ->assertJsonValidationErrors('glosa');
    }

    public function test_movimiento_valida_cada_item(): void
    {
        // producto = LINK o NOREG: solo dígitos (que exista lo verifica el servicio).
        $items = [
            ['producto' => '-1', 'cantidad' => 1],
            ['producto' => 1363, 'cantidad' => 0],
            ['producto' => 1363, 'cantidad' => -2],
            ['producto' => 1363, 'cantidad' => '1.23456'],
            ['producto' => 'abc', 'cantidad' => 'x'],
            ['producto' => 1363, 'cantidad' => 1000000],
        ];

        $this->postJson('/movimientos', $this->movimiento(['items' => $items]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.producto', 'items.1.cantidad', 'items.2.cantidad', 'items.3.cantidad',
                'items.4.producto', 'items.4.cantidad', 'items.5.cantidad',
            ]);
    }

    public function test_movimiento_acepta_el_producto_por_link_o_noreg(): void
    {
        $items = [
            ['producto' => '2080100000054', 'cantidad' => 1],
            ['producto' => 1364, 'cantidad' => 1],
            ['producto' => '1.5', 'cantidad' => 1],
            ['producto' => str_repeat('9', 33), 'cantidad' => 1],
        ];

        // El documento inválido evita llegar a la base.
        $respuesta = $this->postJson('/movimientos', $this->movimiento(['items' => $items, 'documento' => '']))
            ->assertJsonValidationErrors(['items.2.producto', 'items.3.producto']);

        $respuesta->assertJsonMissingValidationErrors(['items.0.producto', 'items.1.producto']);
    }

    public function test_movimiento_en_el_formato_de_la_vista(): void
    {
        // public/js/movimientos.js envía tipo = salida|entrada y movimiento = cuenta del tipo.
        $vista = [
            'tipo' => 'salida', 'movimiento' => '593109', 'detalle' => 'POR CONTEO', 'documento' => '',
            'turno' => '2', 'items' => [['producto' => '2080100000054', 'cantidad' => 1, 'pu' => 9]],
        ];

        $this->postJson('/movimientos', $vista)
            ->assertJsonValidationErrors('documento')
            ->assertJsonMissingValidationErrors(['sentido', 'tipo', 'glosa']);

        $this->postJson('/movimientos', ['movimiento' => '999999'] + $vista)
            ->assertJsonValidationErrors(['tipo' => 'El tipo de movimiento no existe.']);

        $this->postJson('/movimientos', ['detalle' => str_repeat('x', 65)] + $vista)
            ->assertJsonValidationErrors('glosa');
    }

    public function test_traslado_acepta_link_o_noreg_y_almacenes_opcionales(): void
    {
        $this->postJson('/traslados', $this->traslado([
            'origen' => '2080100000053', 'destino' => 1364, 'cantidad_origen' => 0,
            'almacen_origen' => '20801', 'almacen_destino' => str_repeat('2', 33),
        ]))
            ->assertJsonValidationErrors(['cantidad_origen', 'almacen_destino'])
            ->assertJsonMissingValidationErrors(['origen', 'destino', 'almacen_origen']);

        $this->postJson('/traslados', $this->traslado(['origen' => '20801-53', 'destino' => '2080100000053']))
            ->assertJsonValidationErrors(['origen' => 'El producto origen no es válido.']);
    }

    public function test_movimiento_limita_la_cantidad_de_productos(): void
    {
        $items = array_fill(0, config('inventario.max_productos') + 1, ['producto' => 1363, 'cantidad' => 1]);

        $this->postJson('/movimientos', $this->movimiento(['items' => $items]))
            ->assertJsonValidationErrors('items');
    }

    public function test_movimiento_no_acepta_fechas_futuras_ni_mal_escritas(): void
    {
        foreach ([now()->addDay()->toDateString(), '16/12/2026', '2026-13-01'] as $fecha) {
            $this->postJson('/movimientos', $this->movimiento(['fecha' => $fecha]))
                ->assertJsonValidationErrors('fecha');
        }
    }

    public function test_traslado_exige_los_campos_obligatorios(): void
    {
        $this->postJson('/traslados', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['origen', 'destino', 'cantidad_origen', 'cantidad_destino']);
    }

    public function test_traslado_rechaza_origen_igual_a_destino(): void
    {
        $this->postJson('/traslados', $this->traslado(['destino' => 1363]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destino' => 'distinto del origen']);
    }

    public function test_traslado_valida_cantidades_y_fecha(): void
    {
        $this->postJson('/traslados', $this->traslado([
            'cantidad_origen' => 0,
            'cantidad_destino' => '0.00001',
            'fecha' => now()->addDay()->toDateString(),
        ]))->assertJsonValidationErrors(['cantidad_origen', 'cantidad_destino', 'fecha']);

        $this->postJson('/traslados', $this->traslado(['cantidad_origen' => -1, 'origen' => 'x']))
            ->assertJsonValidationErrors(['cantidad_origen', 'origen']);
    }

    public function test_buscador_exige_almacen_y_texto(): void
    {
        $this->getJson('/productos/buscar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['almacen', 'q']);

        $this->getJson('/productos/buscar?almacen=20801')
            ->assertJsonValidationErrors(['q' => 'Escribe qué producto buscar.']);
    }

    public function test_buscador_limita_el_largo_de_los_parametros(): void
    {
        $this->getJson('/productos/buscar?'.http_build_query(['almacen' => str_repeat('2', 33), 'q' => str_repeat('a', 201)]))
            ->assertJsonValidationErrors(['almacen', 'q']);
    }
}
