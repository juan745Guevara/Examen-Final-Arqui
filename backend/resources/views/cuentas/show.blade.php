@extends('layouts.app')
@use('App\Support\Formato')

@section('titulo', $cuenta->DETALLE)

@section('contenido')
    <p class="suave">
        <a href="{{ route('cuentas.index', ['tipo' => $cuenta->esProducto() ? 'productos' : 'cuentas']) }}">‹ Cuentas</a>
        @if ($cuenta->padre)
            · Pertenece a <a href="{{ route('cuentas.show', $cuenta->padre->NOREG) }}">{{ $cuenta->padre->LINK }} {{ $cuenta->padre->DETALLE }}</a>
        @endif
    </p>

    <h1>
        {{ $cuenta->DETALLE }}
        @if ($cuenta->stockBajo())<span class="etiqueta aviso">Stock bajo</span>@endif
    </h1>

    <div class="panel">
        <dl class="datos">
            <div><dt>LINK</dt><dd>{{ $cuenta->LINK }}</dd></div>
            @if ($cuenta->esProducto())
                <div><dt>Código</dt><dd>{{ $cuenta->PRODUCTO }}</dd></div>
                <div><dt>Unidad</dt><dd>{{ $cuenta->UNIDAD }}</dd></div>
                <div><dt>Stock</dt><dd>{{ Formato::cantidad($cuenta->CANTIDAD) }}</dd></div>
                <div><dt>Stock mínimo</dt><dd>{{ Formato::cantidad($cuenta->STOCKMINIMO) }}</dd></div>
                <div><dt>Precio de venta</dt><dd>{{ Formato::numero($cuenta->PV) }}</dd></div>
                <div><dt>Precio de compra</dt><dd>{{ Formato::numero($cuenta->PC, 4) }}</dd></div>
                @if ($cuenta->MARCA)<div><dt>Marca</dt><dd>{{ $cuenta->MARCA }}</dd></div>@endif
                @if ($cuenta->PRESENTACION)<div><dt>Presentación</dt><dd>{{ $cuenta->PRESENTACION }}</dd></div>@endif
                @if ($cuenta->UBICACION)<div><dt>Ubicación</dt><dd>{{ $cuenta->UBICACION }}</dd></div>@endif
                @if ($cuenta->FECHAVENCIMIENTO)<div><dt>Vencimiento</dt><dd>{{ $cuenta->FECHAVENCIMIENTO->format('d/m/Y') }}</dd></div>@endif
            @endif
            <div><dt>Monto</dt><dd @class(['negativo' => (float) $cuenta->MONTO < 0])>{{ Formato::numero($cuenta->MONTO) }}</dd></div>
        </dl>
    </div>

    @if ($hijas->isNotEmpty())
        <h2>Subcuentas</h2>
        <div class="tabla-scroll">
            <table class="tabla-tarjetas">
                <thead><tr><th>LINK</th><th>Descripción</th><th class="num">Monto</th></tr></thead>
                <tbody>
                @foreach ($hijas as $hija)
                    <tr>
                        <td class="principal"><a href="{{ route('cuentas.show', $hija->NOREG) }}">{{ $hija->LINK }}</a></td>
                        <td data-titulo="Descripción">{{ $hija->DETALLE }}</td>
                        <td data-titulo="Monto" @class(['num', 'negativo' => (float) $hija->MONTO < 0])>{{ Formato::numero($hija->MONTO) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>Movimientos</h2>
    @if ($movimientos->isEmpty())
        <div class="panel vacio">Sin movimientos registrados.</div>
    @else
        <div class="tabla-scroll">
            <table class="tabla-tarjetas">
                <thead>
                <tr><th>Fecha</th><th>Detalle</th><th>Documento</th><th class="num">Cantidad</th><th class="num">Monto</th><th>Usuario</th></tr>
                </thead>
                <tbody>
                @foreach ($movimientos as $mov)
                    <tr>
                        <td class="principal">{{ $mov->FECHA?->format('d/m/Y') }}</td>
                        <td data-titulo="Detalle"><a href="{{ route('registros.show', $mov->NOREG) }}">{{ $mov->DETALLE }}</a></td>
                        <td data-titulo="Documento">{{ $mov->NUMOP }}</td>
                        <td data-titulo="Cantidad" @class(['num', 'negativo' => (float) $mov->CANTIDAD < 0])>{{ Formato::cantidad($mov->CANTIDAD) }}</td>
                        <td data-titulo="Monto" @class(['num', 'negativo' => (float) $mov->MONTO < 0])>{{ Formato::numero($mov->MONTO) }}</td>
                        <td data-titulo="Usuario">{{ $mov->NICK }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        {{ $movimientos->links('partials.paginacion') }}
    @endif
@endsection
