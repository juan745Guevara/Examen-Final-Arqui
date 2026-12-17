<?php

namespace App\Http\Controllers;

use App\Services\Almacen\LineasMovimiento;
use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Traslado de productos entre almacenes (requisito c). Solo JSON: la vista es del frontend.
 */
class TrasladoController extends Controller
{
    public function store(Request $request, RegistrarTraslado $trasladar): JsonResponse
    {
        $datos = $request->validate([
            'cuenta_origen' => ['required', 'string', 'max:32'],
            'cuenta_destino' => ['required', 'string', 'max:32', 'different:cuenta_origen'],
            'cantidad_origen' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'cantidad_destino' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'fecha' => ['required', 'date_format:Y-m-d'],
        ], [
            'cuenta_origen.required' => 'Selecciona el producto de origen.',
            'cuenta_destino.required' => 'Selecciona el producto de destino.',
            'cuenta_destino.different' => 'La cuenta de origen y la de destino deben ser distintas.',
            'cantidad_origen.required' => 'Ingresa la cantidad de origen.',
            'cantidad_destino.required' => 'Ingresa la cantidad de destino.',
            'cantidad_origen.gt' => 'La cantidad debe ser mayor que cero.',
            'cantidad_destino.gt' => 'La cantidad debe ser mayor que cero.',
            '*.decimal' => 'La cantidad admite hasta 4 decimales.',
            'fecha.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
        ]);

        try {
            $resultado = $trasladar->ejecutar(
                $datos['cuenta_origen'],
                $datos['cuenta_destino'],
                (string) $datos['cantidad_origen'],
                (string) $datos['cantidad_destino'],
                $datos['fecha'],
                $request->user()->username,
            );
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return response()->json([
                    'message' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.',
                ], 409);
            }

            throw $e;
        }

        return response()->json($resultado + [
            'message' => sprintf(
                'Traslado registrado: %s de %s a %s.',
                LineasMovimiento::texto($datos['cantidad_origen']),
                $resultado['origen']['detalle'],
                $resultado['destino']['detalle'],
            ),
            'url' => route('registros.show', $resultado['dual']),
        ], 201);
    }
}
