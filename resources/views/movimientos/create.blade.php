{{--
    Entradas y Salidas de productos (equivalente a "Salida de Productos" del legacy, docs/legacy/formSalidas.jpg).

    Variables opcionales que puede pasar el controlador:
      $tiposMovimiento  Tipos del combo "Detalle Mov.": [{ clave, etiqueta, cuenta?, naturaleza?: 'salida'|'entrada' }]
                        o [clave => etiqueta]. Si no se pasa, se cargan de GET movimientos.tipos
                        ({ sentidos, tipos: [{ clave, etiqueta, cuenta }] }, MovimientoController@tipos).
      $almacenes        Se pasa tal cual al buscador (partials/buscador).
      $almacen          LINK del almacén preseleccionado en el buscador (por defecto inventario.ajuste.cuenta_stock).
      $tipo             'salida' (defecto) o 'entrada'.

    Envía POST JSON a movimientos.store (MovimientoController@store):
      { sentido: 'salida'|'entrada', tipo: <clave>, glosa, documento, fecha, items: [{ producto: NOREG, cantidad }] }
    y espera 201 { dual, noregs, total, message }, 422 { errors } o 409 { message } (producto bloqueado).
--}}
@extends('layouts.app')

@section('titulo', 'Entradas y salidas')

@php
    $tipos = collect($tiposMovimiento ?? [])
        ->map(function ($t, $clave) {
            if (is_array($t) || is_object($t)) {
                $t = (array) $t;
                return [
                    'clave' => (string) ($t['clave'] ?? $clave),
                    'etiqueta' => trim((string) ($t['etiqueta'] ?? $t['detalle'] ?? $t['DETALLE'] ?? $clave)),
                    'cuenta' => (string) ($t['cuenta'] ?? $t['LINK'] ?? ''),
                    'naturaleza' => $t['naturaleza'] ?? null,
                ];
            }
            return ['clave' => (string) $clave, 'etiqueta' => trim((string) $t), 'cuenta' => '', 'naturaleza' => null];
        })
        ->values();
    $ruta = fn ($n) => \Illuminate\Support\Facades\Route::has($n);
    $urlTipos = $tipos->isEmpty() && $ruta('movimientos.tipos') ? route('movimientos.tipos') : '';
    // Enlace "Ver registro" solo para quien puede abrir REGISTRO (ADMIN).
    $urlRegistro = $ruta('registros.show') && auth()->user()?->tieneRol('admin') ? route('registros.show', 999999999) : '';

    $tipoInicial = in_array($tipo ?? null, ['salida', 'entrada'], true) ? $tipo : 'salida';
    $urlRegistrar = $ruta('movimientos.store') ? route('movimientos.store') : url('/movimientos');
    $urlCancelar = auth()->user()->rutaInicio();
@endphp

@section('contenido')
    <div id="movimientos" class="movimientos"
         data-registrar="{{ $urlRegistrar }}"
         data-tipos="{{ $urlTipos }}"
         data-registro="{{ $urlRegistro }}"
         data-almacen="{{ $almacen ?? config('inventario.ajuste.cuenta_stock', '20801') }}"
         data-stock-negativo="{{ config('inventario.permitir_stock_negativo') ? '1' : '0' }}">

        <h1 id="mov-titulo">Salida de productos</h1>

        <div class="panel" id="mov-mensaje" role="status" hidden></div>

        <form id="mov-cabecera" class="panel mov-cabecera" novalidate>
            <fieldset class="opciones mov-tipo">
                <legend>Tipo de documento</legend>
                <label><input type="radio" name="tipo" value="salida" @checked($tipoInicial === 'salida')> Salida</label>
                <label><input type="radio" name="tipo" value="entrada" @checked($tipoInicial === 'entrada')> Entrada</label>
            </fieldset>

            <div class="filtros">
                <label>Nº Doc
                    <input type="text" id="mov-documento" maxlength="20" inputmode="numeric" autocomplete="off" required
                           pattern="[\p{L}\p{N}\-\/]+" title="Solo letras, números, - y /">
                </label>
                <label>Fecha
                    <input type="date" id="mov-fecha" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
                </label>
                <label>Turno
                    <select id="mov-turno">
                        <option value="1">Mañana</option>
                        <option value="2">Tarde</option>
                        <option value="3">Noche</option>
                    </select>
                </label>
            </div>

            <div class="filtros">
                <label class="mov-angosto">Detalle Mov.
                    <select id="mov-movimiento" required>
                        @forelse ($tipos as $t)
                            <option value="{{ $t['clave'] }}" data-cuenta="{{ $t['cuenta'] }}" data-naturaleza="{{ $t['naturaleza'] }}">{{ $t['etiqueta'] }}</option>
                        @empty
                            <option value="" disabled selected>Cargando tipos…</option>
                        @endforelse
                    </select>
                </label>
                <label class="mov-ancho">Detalle (glosa)
                    <input type="text" id="mov-detalle" maxlength="64" autocomplete="off" placeholder="ej.: POR CONTEO EN PRODUCTOS">
                </label>
            </div>
        </form>

        <form id="mov-item" class="panel mov-item" novalidate>
            <div class="filtros">
                <label class="mov-ancho">Producto
                    <span class="mov-producto">
                        <input type="search" id="mov-producto" autocomplete="off" enterkeyhint="search"
                               placeholder="Código o descripción (varios con ;)" aria-describedby="mov-producto-info">
                        <button type="button" class="boton secundario" id="mov-abrir-buscador" aria-label="Buscar producto">Buscar</button>
                    </span>
                </label>
                <label class="mov-angosto">Cantidad
                    <input type="number" id="mov-cantidad" min="0" step="any" inputmode="decimal" enterkeyhint="done">
                </label>
            </div>
            <p id="mov-producto-info" class="suave mov-info">Ningún producto seleccionado.</p>
            <div class="acciones mov-botones-item">
                <button type="submit" class="boton" id="mov-agregar">Agregar</button>
                <button type="button" class="boton secundario" id="mov-eliminar" disabled>Eliminar</button>
            </div>
        </form>

        <div class="tabla-scroll mov-lista">
            <table class="tabla-tarjetas">
                <thead>
                <tr>
                    <th>Código</th><th>Movimiento</th><th class="num">Cantidad</th><th>Producto</th>
                    <th class="num">PU</th><th class="num">Sub_Total</th><th><span class="oculto">Quitar</span></th>
                </tr>
                </thead>
                <tbody id="mov-items"></tbody>
            </table>
            <div class="vacio" id="mov-vacio">Busca un producto, indica la cantidad y pulsa Agregar.</div>
        </div>

        <div class="mov-pie">
            <div class="mov-total">
                <span class="suave">Total en documento</span>
                <strong id="mov-total">0.00000</strong>
            </div>
            <label class="mov-imprimir"><input type="checkbox" id="mov-imprimir-al-registrar"> Imprimir al registrar</label>
            <div class="acciones mov-acciones">
                <button type="button" class="boton secundario" id="mov-imprimir" onclick="window.print()">Imprimir</button>
                <button type="button" class="boton" id="mov-registrar" disabled>Registrar</button>
                <button type="button" class="boton secundario" id="mov-borrar">Borrar todo</button>
                <a class="boton secundario" id="mov-cancelar" href="{{ $urlCancelar }}">Cancelar</a>
            </div>
        </div>
    </div>

    @include('partials.buscador', ['almacenes' => $almacenes ?? null])
    <script src="{{ asset('js/movimientos.js') }}"></script>
@endsection
