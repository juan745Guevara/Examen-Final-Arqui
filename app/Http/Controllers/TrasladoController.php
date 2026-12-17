<?php

namespace App\Http\Controllers;

use App\Services\Almacen\BuscarProductos;
use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Traslados entre almacenes (requisito c): pantalla de formTraslados y su API JSON.
 */
class TrasladoController extends Controller
{
    /** GET /traslados/nuevo: pantalla de traslados (resources/views/traslados/create). */
    public function create(BuscarProductos $buscador): View
    {
        return view('traslados.create', [
            'almacenes' => $buscador->almacenes(),
            'almacen' => config('inventario.ajuste.cuenta_stock'),
        ]);
    }

    /**
     * POST /traslados
     *
     * {
     *   "origen": "2080100000053",   (CUENTAS.LINK o NOREG del producto que sale)
     *   "destino": "2080100000054",  (CUENTAS.LINK o NOREG del producto que entra)
     *   "cantidad_origen": 2,
     *   "cantidad_destino": 2,
     *   "fecha": "2026-12-16",       (opcional, hoy por defecto)
     *   "almacen_origen": "20801",   (opcional: el producto debe ser de ese almacén)
     *   "almacen_destino": "20801"   (opcional)
     * }
     *
     * 201 {dual, noregs, diferencia} · 422 validación o stock · 409 producto bloqueado por otro usuario.
     */
    public function store(Request $request, RegistrarTraslado $registrar): JsonResponse
    {
        $cantidad = ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'];

        $datos = $request->validate([
            'origen' => ['required', 'regex:/^(?!0+$)\d{1,32}$/'],
            'destino' => ['required', 'regex:/^(?!0+$)\d{1,32}$/', 'different:origen'],
            'cantidad_origen' => $cantidad,
            'cantidad_destino' => $cantidad,
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'almacen_origen' => ['nullable', 'string', 'max:32'],
            'almacen_destino' => ['nullable', 'string', 'max:32'],
        ], [
            'origen.regex' => 'El producto origen no es válido.',
            'destino.regex' => 'El producto destino no es válido.',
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
                $datos['origen'],   // texto = LINK, número = NOREG
                $datos['destino'],
                (string) $datos['cantidad_origen'],
                (string) $datos['cantidad_destino'],
                $request->user()->username,
                isset($datos['fecha']) ? Carbon::parse($datos['fecha']) : null,
                $datos['almacen_origen'] ?? null,
                $datos['almacen_destino'] ?? null,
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
