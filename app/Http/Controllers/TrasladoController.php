<?php

namespace App\Http\Controllers;

use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * API de traslados entre almacenes (requisito c) para la vista de formTraslados.
 * Responde JSON: la vista la arma el frontend (Blade + JS) consumiendo este endpoint.
 */
class TrasladoController extends Controller
{
    /**
     * POST /traslados
     *
     * {
     *   "origen": 1363,              (CUENTAS.NOREG del producto que sale)
     *   "destino": 1364,             (CUENTAS.NOREG del producto que entra)
     *   "cantidad_origen": 2,
     *   "cantidad_destino": 2,
     *   "fecha": "2026-12-16"        (opcional, hoy por defecto)
     * }
     *
     * 201 {dual, noregs, diferencia} · 422 validación o stock · 409 producto bloqueado por otro usuario.
     */
    public function store(Request $request, RegistrarTraslado $registrar): JsonResponse
    {
        $cantidad = ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'];

        $datos = $request->validate([
            'origen' => ['required', 'integer', 'min:1'],
            'destino' => ['required', 'integer', 'min:1', 'different:origen'],
            'cantidad_origen' => $cantidad,
            'cantidad_destino' => $cantidad,
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'destino.different' => 'El producto destino debe ser distinto del origen.',
            'cantidad_origen.gt' => 'La cantidad de origen debe ser mayor que cero.',
            'cantidad_destino.gt' => 'La cantidad de destino debe ser mayor que cero.',
            'cantidad_origen.decimal' => 'La cantidad admite hasta 4 decimales.',
            'cantidad_destino.decimal' => 'La cantidad admite hasta 4 decimales.',
        ], [
            'origen' => 'producto origen',
            'destino' => 'producto destino',
            'cantidad_origen' => 'cantidad de origen',
            'cantidad_destino' => 'cantidad de destino',
        ]);

        try {
            $resultado = $registrar->ejecutar(
                (int) $datos['origen'],
                (int) $datos['destino'],
                (string) $datos['cantidad_origen'],
                (string) $datos['cantidad_destino'],
                $request->user()->username,
                isset($datos['fecha']) ? Carbon::parse($datos['fecha']) : null,
            );
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return response()->json([
                    'message' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.',
                ], 409);
            }

            throw $e;
        }

        return response()->json($resultado + ['message' => 'Traslado registrado.'], 201);
    }
}
