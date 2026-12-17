<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="barra">
    <div class="contenido">
        <a class="marca" href="{{ auth()->user()?->rutaInicio() ?? route('login') }}">{{ config('app.name') }}</a>
        @auth
            <nav>
                {{-- Menú según rol: ADMIN ve todo; ALMACEN solo almacén y ajuste de stock. --}}
                @if (auth()->user()->tieneRol('admin'))
                    <a href="{{ route('cuentas.index') }}" @class(['activo' => request()->routeIs('cuentas.*')])>Cuentas</a>
                    <a href="{{ route('registros.index') }}" @class(['activo' => request()->routeIs('registros.*')])>Registro</a>
                @endif
                <a href="{{ route('almacen.create') }}" @class(['activo' => request()->routeIs('almacen.*')])>Almacén</a>
                <a href="{{ route('ajuste.index') }}" @class(['activo' => request()->routeIs('ajuste.*')])>Ajuste de stock</a>
                @if (auth()->user()->tieneRol('admin'))
                    <a href="{{ route('estado') }}" @class(['activo' => request()->routeIs('estado')])>Estado</a>
                @endif
            </nav>
        @endauth
        @auth
            <div class="sesion">
                <span class="suave" title="{{ auth()->user()->nombre }}">{{ auth()->user()->username }} · {{ mb_strtoupper(auth()->user()->rol) }}</span>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Salir</button>
                </form>
            </div>
        @endauth
    </div>
</header>

<main class="contenido">
    @if (session('exito'))
        <div class="panel exito" role="status">{{ session('exito') }}</div>
    @endif

    @if ($errors->any())
        <div class="panel errores">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @yield('contenido')
</main>
</body>
</html>
