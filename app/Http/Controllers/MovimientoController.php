<?php

namespace App\Http\Controllers;

use App\Services\Almacen\BuscarProductos;
use App\Services\Almacen\LineasSalidaEntrada;
use App\Services\Almacen\RegistrarSalidaEntrada;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Entradas y salidas de almacén (requisito b): pantalla de formSalidas y su API JSON.
 */
class MovimientoController extends Controller
{
    /** GET /movimientos/nuevo: pantalla de entradas y salidas (resources/views/movimientos/create). */
    public function create(Request $request, BuscarProductos $buscador): View
    {
        // La vista usa "clave" como valor del combo y lo envía como "tipo" a POST /movimientos.
        $tipos = collect(config('inventario.movimientos'))
            ->map(fn (array $tipo, string $clave) => [
                'clave' => $clave,
                'etiqueta' => $tipo['etiqueta'],
                'cuenta' => $tipo['cuenta'],
                'naturaleza' => null,
            ])
            ->values();

        return view('movimientos.create', [
            'tiposMovimiento' => $tipos,
            'almacenes' => $buscador->almacenes(),
            'almacen' => config('inventario.ajuste.cuenta_stock'),
            'tipo' => $request->query('tipo') === LineasSalidaEntrada::ENTRADA ? LineasSalidaEntrada::ENTRADA : LineasSalidaEntrada::SALIDA,
        ]);
    }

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
     *   "items": [{"producto": "2080100000054", "cantidad": 4}, …]   (producto = CUENTAS.LINK o NOREG)
     * }
     *
     * También acepta el formato de la vista (public/js/movimientos.js):
     *   {"tipo": "salida", "movimiento": "593109", "detalle": "<glosa>", …}; turno y pu se ignoran
     *   (el legacy graba TURNO 0 y el costo se lee de CUENTAS).
     *
     * 201 {dual, noregs, total} · 422 validación o stock · 409 producto bloqueado por otro usuario.
     */
    public function store(Request $request, RegistrarSalidaEntrada $registrar): JsonResponse
    {
        $this->normalizarFormatoVista($request);

        $datos = $request->validate([
            'sentido' => ['required', Rule::in([LineasSalidaEntrada::SALIDA, LineasSalidaEntrada::ENTRADA])],
            'tipo' => ['required', 'string', Rule::in(array_keys(config('inventario.movimientos')))],
            'glosa' => ['nullable', 'string', 'max:64'],
            'documento' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN\-\/]+$/u'],
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventario.max_productos')],
            'items.*.producto' => ['required', 'regex:/^(?!0+$)\d{1,32}$/'],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
        ], [
            'tipo.in' => 'El tipo de movimiento no existe.',
            'sentido.in' => 'Indica si es entrada o salida.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.producto.regex' => 'El producto seleccionado no es válido.',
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

    /**
     * Traduce los nombres de campos de la vista a los de la API:
     * tipo (salida|entrada) → sentido, movimiento (cuenta del tipo) → tipo, detalle → glosa.
     */
    private function normalizarFormatoVista(Request $request): void
    {
        $sentidos = [LineasSalidaEntrada::SALIDA, LineasSalidaEntrada::ENTRADA];

        if (! $request->has('sentido') && in_array($request->input('tipo'), $sentidos, true)) {
            $cuenta = (string) $request->input('movimiento', '');
            $clave = collect(config('inventario.movimientos'))->search(fn (array $tipo) => $tipo['cuenta'] === $cuenta);

            $request->merge([
                'sentido' => $request->input('tipo'),
                'tipo' => $clave === false ? $cuenta : $clave,
            ]);
        }

        if (! $request->has('glosa') && $request->has('detalle')) {
            $request->merge(['glosa' => $request->input('detalle')]);
        }
    }
}
