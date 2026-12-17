<?php

namespace App\Http\Controllers;

use App\Models\Registro;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegistroController extends Controller
{
    /** Días que se muestran si no se indica rango ni documento (REGISTRO tiene >600 mil filas). */
    public const DIAS_POR_DEFECTO = 30;

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'numop' => ['nullable', 'string', 'max:16'],
            'q' => ['nullable', 'string', 'max:100'],
            'sesion' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        $sesion = isset($filtros['sesion']) ? (int) $filtros['sesion'] : null;

        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;
        $numop = $filtros['numop'] ?? null;

        // Sin rango ni documento se limita a los últimos días para no ordenar toda la tabla.
        if (! $desde && ! $hasta && ! $numop) {
            $desde = now()->subDays(self::DIAS_POR_DEFECTO)->toDateString();
        }

        $registros = Registro::query()
            ->select(['NOREG', 'FECHA', 'DETALLE', 'NUMOP', 'ULINK', 'CANTIDAD', 'PU', 'MONTO', 'NICK', 'DUAL', 'TIPO_SESION'])
            ->with('cuenta:NOREG,LINK,DETALLE')
            ->entreFechas($desde, $hasta)
            ->documento($numop)
            ->buscar($filtros['q'] ?? null)
            ->tipoSesion($sesion)
            ->recientes()
            ->simplePaginate(50)
            ->withQueryString();

        return view('registros.index', [
            'registros' => $registros,
            'desde' => $desde,
            'hasta' => $hasta,
            'numop' => $numop,
            'q' => $filtros['q'] ?? '',
            'sesion' => $sesion,
        ]);
    }

    /** Muestra un movimiento junto con las demás líneas de su operación (mismo DUAL). */
    public function show(Registro $registro): View
    {
        $registro->load('cuenta:NOREG,LINK,DETALLE');

        $lineas = $registro->DUAL
            ? $registro->operacion()->with('cuenta:NOREG,LINK,DETALLE')->orderBy('NOREG')->limit(500)->get()
            : collect([$registro]);

        return view('registros.show', compact('registro', 'lineas'));
    }
}
