<?php

namespace App\Http\Controllers;

use App\Services\EstadoBaseDatos;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class EstadoController extends Controller
{
    public function __construct(private readonly EstadoBaseDatos $estado) {}

    /** Página de inicio: muestra el estado de la conexión con store.fdb. */
    public function index(): View
    {
        return view('estado', ['estado' => $this->estado->verificar()]);
    }

    /** Mismo estado en JSON (útil para monitoreo o clientes móviles). */
    public function json(): JsonResponse
    {
        $estado = $this->estado->verificar();

        if (! config('app.debug')) {
            $estado['error'] = $estado['error'] ? 'No se pudo conectar con la base de datos.' : null;
        }

        return response()->json($estado, $estado['conectado'] ? 200 : 503);
    }
}
