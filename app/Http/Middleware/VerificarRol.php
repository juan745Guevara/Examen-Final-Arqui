<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('rol:almacen') o 'rol:admin'.
 * ADMIN pasa siempre; los demás solo si su rol está en la lista.
 */
class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! method_exists($usuario, 'tieneRol') || ! $usuario->tieneRol(...$roles)) {
            abort(403, 'Tu usuario no tiene permiso para entrar a esta opción.');
        }

        return $next($request);
    }
}
