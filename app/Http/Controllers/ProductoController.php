<?php

namespace App\Http\Controllers;

use App\Services\Almacen\BuscarProductos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API del buscador modal (Buscador.jpg) que usan las vistas de entradas/salidas y traslados.
 */
class ProductoController extends Controller
{
    /** GET /almacenes: combo Almacén/Sucursal (cuentas hijas de 208). */
    public function almacenes(BuscarProductos $buscador): JsonResponse
    {
        return response()->json($buscador->almacenes());
    }

    /**
     * GET /productos/buscar?almacen=20801&q=ajinomen;Gallina
     *
     * 200 [{NOREG, LINK, PRODUCTO, DETALLE, PU, PV, CANTIDAD, UNIDAD, PC}, …] (máx. 50, por DETALLE).
     * PU = precio de venta (columna PU del buscador legacy); PC = costo, que es el que usan los registros.
     * NOREG es el que se envía como "producto" a POST /movimientos y como origen/destino a POST /traslados.
     */
    public function buscar(Request $request, BuscarProductos $buscador): JsonResponse
    {
        $datos = $request->validate([
            'almacen' => ['required', 'string', 'max:32'],
            'q' => ['required', 'string', 'max:200'],
        ], [
            'q.required' => 'Escribe qué producto buscar.',
        ], [
            'almacen' => 'almacén',
            'q' => 'texto de búsqueda',
        ]);

        $almacen = trim($datos['almacen']);

        if (! $buscador->esAlmacen($almacen)) {
            return response()->json([
                'message' => 'El almacén no existe.',
                'errors' => ['almacen' => ['El almacén no existe.']],
            ], 422);
        }

        return response()->json($buscador->buscar($almacen, $datos['q']));
    }
}
