<?php

namespace App\Http\Controllers;

use App\Enums\TipoMovimiento;
use App\Models\Cuenta;
use App\Models\Registro;
use App\Services\Almacen\RegistrarMovimiento;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AlmacenController extends Controller
{
    public function create(Request $request): View
    {
        return view('almacen.create', [
            'tipos' => TipoMovimiento::cases(),
            'usuario' => $request->session()->get('almacen.usuario', ''),
        ]);
    }

    /** Búsqueda de productos para el formulario (JSON). */
    public function buscar(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'max:100']])['q'];

        $productos = Cuenta::query()
            ->select(['NOREG', 'DETALLE', 'PRODUCTO', 'LINK', 'UNIDAD', 'CANTIDAD', 'PC'])
            ->tipo('productos')
            ->buscar($q)
            ->orderBy('DETALLE')
            ->limit(15)
            ->get()
            ->map(fn (Cuenta $c) => [
                'noreg' => $c->NOREG,
                'detalle' => $c->DETALLE,
                'codigo' => $c->PRODUCTO ?: $c->LINK,
                'unidad' => $c->UNIDAD,
                'stock' => (float) $c->CANTIDAD,
                'costo' => (float) $c->PC,
            ]);

        return response()->json($productos);
    }

    public function store(Request $request, RegistrarMovimiento $registrar): RedirectResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::enum(TipoMovimiento::class)],
            'usuario' => ['required', 'string', 'max:32', 'regex:/^[\pL\pN._\- ]+$/u'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventario.max_productos')],
            'items.*.producto' => ['required', 'integer', 'min:1'],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
        ], [
            'items.required' => 'Agrega al menos un producto.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'items.*.cantidad.decimal' => 'La cantidad admite hasta 4 decimales.',
        ]);

        try {
            $dual = $registrar->ejecutar(TipoMovimiento::from($datos['tipo']), $datos['items'], $datos['usuario']);
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return back()->withInput()->withErrors([
                    'items' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.',
                ]);
            }

            throw $e;
        }

        $request->session()->put('almacen.usuario', mb_strtoupper(trim($datos['usuario'])));

        $primera = Registro::where('DUAL', $dual)->min('NOREG');

        return redirect()
            ->route('registros.show', $primera)
            ->with('exito', 'Movimiento de almacén registrado.');
    }
}
