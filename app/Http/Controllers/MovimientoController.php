<?php

namespace App\Http\Controllers;

use App\Services\Almacen\LineasSalidaEntrada;
use App\Services\Almacen\RegistrarSalidaEntrada;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * API de entradas y salidas de almacén (requisito b) para la vista de formSalidas.
 * Responde JSON: la vista la arma el frontend (Blade + JS) consumiendo estos endpoints.
 */
class MovimientoController extends Controller
{
    /** GET /movimientos/tipos: opciones del combo "Detalle Mov." (Merma, …). */
    public function tipos(): JsonResponse
    {
        $tipos = collect(config('inventario.movimientos'))
            ->map(fn (array $tipo, string $clave) => [
                'clave' => $clave,
                'etiqueta' => $tipo['etiqueta'],
                'cuenta' => $tipo['cuenta'],
            ])
            ->values();

        return response()->json([
            'sentidos' => [LineasSalidaEntrada::SALIDA, LineasSalidaEntrada::ENTRADA],
            'tipos' => $tipos,
        ]);
    }

    /**
     * POST /movimientos
     *
     * {
     *   "sentido": "salida" | "entrada",
     *   "tipo": "merma",
     *   "glosa": "POR CONTEO EN PRODUCTOS",
     *   "documento": "123456",
     *   "fecha": "2026-12-16",              (opcional, hoy por defecto)
     *   "items": [{"producto": 1324, "cantidad": 4}, …]   (producto = CUENTAS.NOREG)
     * }
     *
     * 201 {dual, noregs, total} · 422 validación o stock · 409 producto bloqueado por otro usuario.
     */
    public function store(Request $request, RegistrarSalidaEntrada $registrar): JsonResponse
    {
        $datos = $request->validate([
            'sentido' => ['required', Rule::in([LineasSalidaEntrada::SALIDA, LineasSalidaEntrada::ENTRADA])],
            'tipo' => ['required', 'string', Rule::in(array_keys(config('inventario.movimientos')))],
            'glosa' => ['nullable', 'string', 'max:64'],
            'documento' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN\-\/]+$/u'],
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventario.max_productos')],
            'items.*.producto' => ['required', 'integer', 'min:1'],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
        ], [
            'tipo.in' => 'El tipo de movimiento no existe.',
            'sentido.in' => 'Indica si es entrada o salida.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'items.*.cantidad.decimal' => 'La cantidad admite hasta 4 decimales.',
            'documento.regex' => 'El número de documento solo admite letras, números, "-" y "/".',
        ], [
            'documento' => 'número de documento',
        ]);

        try {
            $resultado = $registrar->ejecutar(
                $datos['sentido'],
                $datos['tipo'],
                (string) ($datos['glosa'] ?? ''),
                $datos['documento'],
                array_values($datos['items']),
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

        return response()->json($resultado + [
            'message' => ucfirst($datos['sentido']).' registrada.',
        ], 201);
    }
}
