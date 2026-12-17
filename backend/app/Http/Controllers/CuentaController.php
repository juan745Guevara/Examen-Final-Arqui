<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CuentaController extends Controller
{
    /** Columnas que usa el listado (CUENTAS tiene 56). */
    private const COLUMNAS_LISTADO = [
        'NOREG', 'LINK', 'ULINK', 'DETALLE', 'PRODUCTO', 'UNIDAD', 'MARCA',
        'CANTIDAD', 'PV', 'PC', 'MONTO', 'STOCKMINIMO', 'ESPRODUCTO',
    ];

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'in:productos,cuentas,todos'],
        ]);

        $tipo = $filtros['tipo'] ?? 'productos';

        $cuentas = Cuenta::query()
            ->select(self::COLUMNAS_LISTADO)
            ->buscar($filtros['q'] ?? null)
            ->tipo($tipo)
            ->orderBy('DETALLE')
            ->paginate(25)
            ->withQueryString();

        return view('cuentas.index', [
            'cuentas' => $cuentas,
            'q' => $filtros['q'] ?? '',
            'tipo' => $tipo,
        ]);
    }

    public function show(Cuenta $cuenta): View
    {
        $cuenta->load('padre:NOREG,LINK,DETALLE');

        $movimientos = $cuenta->registros()
            ->select(['NOREG', 'FECHA', 'DETALLE', 'NUMOP', 'CANTIDAD', 'PU', 'MONTO', 'NICK', 'DUAL'])
            ->recientes()
            ->simplePaginate(25);

        $hijas = $cuenta->esProducto()
            ? collect()
            : $cuenta->hijas()->select(['NOREG', 'LINK', 'DETALLE', 'MONTO', 'ESPRODUCTO'])->orderBy('LINK')->limit(200)->get();

        return view('cuentas.show', compact('cuenta', 'movimientos', 'hijas'));
    }
}
