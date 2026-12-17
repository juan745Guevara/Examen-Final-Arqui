<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['rol' => \App\Http\Middleware\VerificarRol::class]);

        // El rol se verifica antes de resolver {cuenta}/{registro}: sin permiso, ni se consulta la base.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\VerificarRol::class,
        );

        // Con sesión iniciada, /login lleva a la pantalla inicial de su rol.
        $middleware->redirectUsersTo(fn ($request) => method_exists($request->user(), 'rutaInicio')
            ? $request->user()->rutaInicio()
            : '/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
