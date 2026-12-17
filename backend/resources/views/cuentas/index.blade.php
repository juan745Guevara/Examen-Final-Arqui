@extends('layouts.app')
@use('App\Support\Formato')

@section('titulo', 'Cuentas')

@section('contenido')
    <h1>Cuentas y productos</h1>

    <form class="filtros" method="get" action="{{ route('cuentas.index') }}">
        <label>Buscar
            <input type="search" name="q" value="{{ $q }}" placeholder="Descripción, código de barras o LINK" maxlength="100">
        </label>
        <label>Tipo
            <select name="tipo">
                <option value="productos" @selected($tipo === 'productos')>Productos</option>
                <option value="cuentas" @selected($tipo === 'cuentas')>Cuentas contables</option>
                <option value="todos" @selected($tipo === 'todos')>Todos</option>
            </select>
        </label>
        <button class="boton" type="submit">Buscar</button>
    </form>

    @if ($cuentas->isEmpty())
        <div class="panel vacio">No se encontraron resultados.</div>
    @else
        <div class="tabla-scroll">
            <table class="tabla-tarjetas">
                <thead>
                <tr>
                    <th>Descripción</th>
                    <th>Código</th>
                    <th>Unidad</th>
                    <th class="num">Stock</th>
                    <th class="num">P. venta</th>
                    <th class="num">Monto</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($cuentas as $cuenta)
                    <tr>
                        <td class="principal">
                            <a href="{{ route('cuentas.show', $cuenta->NOREG) }}">{{ $cuenta->DETALLE }}</a>
                            @if ($cuenta->MARCA)<div class="suave">{{ $cuenta->MARCA }}</div>@endif
                            @if ($cuenta->stockBajo())<span class="etiqueta aviso">Stock bajo</span>@endif
                        </td>
                        <td data-titulo="Código">{{ $cuenta->PRODUCTO ?: $cuenta->LINK }}</td>
                        <td data-titulo="Unidad">{{ $cuenta->UNIDAD }}</td>
                        <td data-titulo="Stock" class="num">{{ $cuenta->esProducto() ? Formato::cantidad($cuenta->CANTIDAD) : '' }}</td>
                        <td data-titulo="P. venta" class="num">{{ $cuenta->esProducto() ? Formato::numero($cuenta->PV) : '' }}</td>
                        <td data-titulo="Monto" @class(['num', 'negativo' => (float) $cuenta->MONTO < 0])>{{ Formato::numero($cuenta->MONTO) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        {{ $cuentas->links('partials.paginacion') }}
    @endif
@endsection
