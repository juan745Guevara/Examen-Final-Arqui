<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script>document.documentElement.classList.add('js');</script>
</head>
<body>
<header class="barra">
    <div class="contenido">
        <a class="marca" href="{{ auth()->user()?->rutaInicio() ?? route('login') }}">{{ config('app.name') }}</a>
        @auth
            <button type="button" class="menu-boton" id="menu-boton" aria-expanded="false" aria-controls="menu-principal">
                <span aria-hidden="true">☰</span> Menú
            </button>
            <div class="menu" id="menu-principal">
                <nav aria-label="Menú principal">
                    {{-- Menú según rol: ADMIN ve todo; ALMACEN solo almacén, entradas/salidas, traslados y ajuste de stock. --}}
                    @if (auth()->user()->tieneRol('admin'))
                        <a href="{{ route('cuentas.index') }}" @class(['activo' => request()->routeIs('cuentas.*')])>Cuentas</a>
                        <a href="{{ route('registros.index') }}" @class(['activo' => request()->routeIs('registros.*')])>Registro</a>
                    @endif
                    <a href="{{ route('almacen.create') }}" @class(['activo' => request()->routeIs('almacen.*')])>Almacén</a>
                    {{-- ADMIN y ALMACEN (tieneRol da acceso total a ADMIN); solo si backend ya expone la pantalla. --}}
                    @if (auth()->user()->tieneRol('almacen'))
                        @if (\Illuminate\Support\Facades\Route::has('movimientos.create'))
                            <a href="{{ route('movimientos.create') }}" @class(['activo' => request()->routeIs('movimientos.*')])>Entradas/Salidas</a>
                        @endif
                        @if (\Illuminate\Support\Facades\Route::has('traslados.create'))
                            <a href="{{ route('traslados.create') }}" @class(['activo' => request()->routeIs('traslados.*')])>Traslados</a>
                        @endif
                    @endif
                    <a href="{{ route('ajuste.index') }}" @class(['activo' => request()->routeIs('ajuste.*')])>Ajuste de stock</a>
                    @if (auth()->user()->tieneRol('admin'))
                        <a href="{{ route('estado') }}" @class(['activo' => request()->routeIs('estado')])>Estado</a>
                    @endif
                </nav>
                <div class="sesion">
                    <span class="suave" title="{{ auth()->user()->nombre }}">{{ auth()->user()->username }} · {{ mb_strtoupper(auth()->user()->rol) }}</span>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">Salir</button>
                    </form>
                </div>
            </div>
            <script>
            (() => {
                const boton = document.getElementById('menu-boton');
                const barra = boton.closest('.barra');
                const cerrar = () => { barra.classList.remove('menu-abierto'); boton.setAttribute('aria-expanded', 'false'); };
                boton.addEventListener('click', () => {
                    const abierto = barra.classList.toggle('menu-abierto');
                    boton.setAttribute('aria-expanded', String(abierto));
                });
                document.addEventListener('keydown', e => { if (e.key === 'Escape' && barra.classList.contains('menu-abierto')) { cerrar(); boton.focus(); } });
                document.addEventListener('click', e => { if (!barra.contains(e.target)) cerrar(); });
            })();
            </script>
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
