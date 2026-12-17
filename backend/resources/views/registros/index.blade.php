@extends('layouts.app')
@use('App\Support\Formato')

@section('titulo', 'Registro')

@section('contenido')
    <h1>Registro de movimientos</h1>

    <form class="filtros" method="get" action="{{ route('registros.index') }}">
        <label>Desde <input type="date" name="desde" value="{{ $desde }}"></label>
        <label>Hasta <input type="date" name="hasta" value="{{ $hasta }}"></label>
        <label>Documento <input type="text" name="numop" value="{{ $numop }}" placeholder="F171-10" maxlength="16"></label>
        <label>Detalle <input type="search" name="q" value="{{ $q }}" maxlength="100"></label>
        <label>Tipo de sesión
            <select name="sesion">
                <option value="">Todas</option>
                @foreach (\App\Support\TipoSesion::NOMBRES as $codigo => $nombre)
                    <option value="{{ $codigo }}" @selected($sesion === $codigo)>{{ $nombre }}</option>
                @endforeach
            </select>
        </label>
        <button class="boton" type="submit">Filtrar</button>
    </form>

    @if ($registros->isEmpty())
        <div class="panel vacio">No hay movimientos con estos filtros.</div>
    @else
        <div class="tabla-scroll">
            <table class="tabla-tarjetas">
                <thead>
                <tr><th>Fecha</th><th>Detalle</th><th>Cuenta</th><th>Documento</th><th class="num">Cantidad</th><th class="num">Monto</th></tr>
                </thead>
                <tbody>
                @foreach ($registros as $registro)
                    <tr>
                        <td class="principal">{{ $registro->FECHA?->format('d/m/Y') }}</td>
                        <td data-titulo="Detalle"><a href="{{ route('registros.show', $registro->NOREG) }}">{{ $registro->DETALLE }}</a></td>
                        <td data-titulo="Cuenta">
                            @if ($registro->cuenta)
                                <a href="{{ route('cuentas.show', $registro->cuenta->NOREG) }}">{{ $registro->cuenta->DETALLE }}</a>
                            @else
                                <span class="suave">{{ $registro->ULINK }}</span>
                            @endif
                        </td>
                        <td data-titulo="Documento">
                            {{ $registro->NUMOP }}
                            <div class="suave">{{ \App\Support\TipoSesion::etiqueta($registro->TIPO_SESION) }}</div>
                        </td>
                        <td data-titulo="Cantidad" @class(['num', 'negativo' => (float) $registro->CANTIDAD < 0])>{{ Formato::cantidad($registro->CANTIDAD) }}</td>
                        <td data-titulo="Monto" @class(['num', 'negativo' => (float) $registro->MONTO < 0])>{{ Formato::numero($registro->MONTO) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        {{ $registros->links('partials.paginacion') }}
    @endif
@endsection
