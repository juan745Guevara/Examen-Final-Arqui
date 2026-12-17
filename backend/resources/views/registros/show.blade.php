@extends('layouts.app')
@use('App\Support\Formato')

@section('titulo', 'Movimiento '.$registro->NOREG)

@section('contenido')
    <p class="suave"><a href="{{ route('registros.index') }}">‹ Registro</a></p>

    <h1>{{ $registro->DETALLE }}</h1>

    <div class="panel">
        <dl class="datos">
            <div><dt>N.º registro</dt><dd>{{ $registro->NOREG }}</dd></div>
            <div><dt>Fecha</dt><dd>{{ $registro->FECHA?->format('d/m/Y') }}</dd></div>
            <div><dt>Documento</dt><dd>{{ $registro->NUMOP ?: '—' }}</dd></div>
            <div><dt>Cuenta</dt><dd>
                @if ($registro->cuenta)
                    <a href="{{ route('cuentas.show', $registro->cuenta->NOREG) }}">{{ $registro->cuenta->DETALLE }}</a>
                @else
                    {{ $registro->ULINK }}
                @endif
            </dd></div>
            @if ($registro->PRODUCTO)<div><dt>Producto</dt><dd>{{ $registro->PRODUCTO }}</dd></div>@endif
            @if ($registro->CANTIDAD !== null)<div><dt>Cantidad</dt><dd>{{ Formato::cantidad($registro->CANTIDAD) }} {{ $registro->UNIDAD }}</dd></div>@endif
            @if ($registro->PU !== null)<div><dt>Precio unitario</dt><dd>{{ Formato::numero($registro->PU, 4) }}</dd></div>@endif
            <div><dt>Monto</dt><dd @class(['negativo' => (float) $registro->MONTO < 0])>{{ Formato::numero($registro->MONTO) }}</dd></div>
            <div><dt>Usuario</dt><dd>{{ $registro->NICK }}</dd></div>
            <div><dt>Tipo de sesión</dt><dd>{{ \App\Support\TipoSesion::etiqueta($registro->TIPO_SESION) }}</dd></div>
        </dl>
    </div>

    @if ($lineas->count() > 1)
        <h2>Líneas de la operación</h2>
        <div class="tabla-scroll">
            <table class="tabla-tarjetas">
                <thead>
                <tr><th>N.º</th><th>Detalle</th><th>Cuenta</th><th class="num">Cantidad</th><th class="num">P. unit.</th><th class="num">Monto</th></tr>
                </thead>
                <tbody>
                @foreach ($lineas as $linea)
                    <tr>
                        <td class="principal">
                            @if ($linea->NOREG === $registro->NOREG)
                                <strong>{{ $linea->NOREG }}</strong>
                            @else
                                <a href="{{ route('registros.show', $linea->NOREG) }}">{{ $linea->NOREG }}</a>
                            @endif
                        </td>
                        <td data-titulo="Detalle">{{ $linea->DETALLE }}</td>
                        <td data-titulo="Cuenta">
                            @if ($linea->cuenta)
                                <a href="{{ route('cuentas.show', $linea->cuenta->NOREG) }}">{{ $linea->cuenta->DETALLE }}</a>
                            @else
                                <span class="suave">{{ $linea->ULINK }}</span>
                            @endif
                        </td>
                        <td data-titulo="Cantidad" class="num">{{ Formato::cantidad($linea->CANTIDAD) }}</td>
                        <td data-titulo="P. unit." class="num">{{ Formato::numero($linea->PU, 4) }}</td>
                        <td data-titulo="Monto" @class(['num', 'negativo' => (float) $linea->MONTO < 0])>{{ Formato::numero($linea->MONTO) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
