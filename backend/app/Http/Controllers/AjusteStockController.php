<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use App\Services\Almacen\AjustarStock;
use App\Services\Almacen\LineasMovimiento;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pantalla SPA de ajuste de stock: la página se carga una vez y el resto va por JSON.
 */
class AjusteStockController extends Controller
{
    public function index(): View
    {
        return view('ajuste-stock.index', [
            'cuentaStock' => config('inventario.ajuste.cuenta_stock'),
            'contrapartida' => config('inventario.ajuste.cuenta_contrapartida'),
        ]);
    }

    /** Busca productos de la cuenta de stock por código (PRODUCTO) o descripción (DETALLE). */
    public function productos(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'max:100']])['q'];

        $productos = Cuenta::query()
            ->select(['NOREG', 'PRODUCTO', 'DETALLE', 'UNIDAD', 'CANTIDAD', 'LINK'])
            ->where('ULINK', config('inventario.ajuste.cuenta_stock'))
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->buscar($q)
            ->orderBy('DETALLE')
            ->limit(50)
            ->get()
            ->map(fn (Cuenta $c) => [
                'noreg' => $c->NOREG,
                'producto' => $c->PRODUCTO ?: $c->LINK,
                'detalle' => $c->DETALLE,
                'unidad' => $c->UNIDAD,
                'cantidad' => LineasMovimiento::texto((string) $c->CANTIDAD),
            ]);

        return response()->json($productos);
    }

    public function store(Request $request, AjustarStock $ajustar): JsonResponse
    {
        $datos = $request->validate([
            'producto' => ['required', 'integer', 'min:1'],
            'stock' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999'],
        ], [
            'producto.required' => 'Selecciona un producto de la lista.',
            'stock.required' => 'Ingresa la cantidad de stock contada.',
            'stock.min' => 'El stock contado no puede ser negativo.',
            'stock.decimal' => 'La cantidad admite hasta 4 decimales.',
        ]);

        try {
            $resultado = $ajustar->ejecutar((int) $datos['producto'], (string) $datos['stock'], $request->user()->username);
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return response()->json([
                    'message' => 'Otro usuario está modificando este producto. Vuelve a intentarlo.',
                ], 409);
            }

            throw $e;
        }

        return response()->json($resultado + [
            'message' => sprintf(
                'Ajuste registrado (%s %s): stock %s → %s.',
                $resultado['tipo'] === 'sobrante' ? 'sobrante' : 'salida',
                LineasMovimiento::texto(ltrim($resultado['diferencia'], '-')),
                LineasMovimiento::texto($resultado['stock_anterior']),
                LineasMovimiento::texto($resultado['stock_nuevo']),
            ),
            'url' => route('registros.show', $resultado['dual']),
        ], 201);
    }
}
