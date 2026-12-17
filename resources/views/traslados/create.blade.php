{{--
    Traslados entre almacenes (equivalente a "Traslados" del legacy, docs/legacy/formTraslados.jpg y traslados.xlsx).

    Variables opcionales que puede pasar el controlador:
      $almacenes  Se pasa tal cual al buscador (partials/buscador).
      $almacen    LINK del almacén inicial de origen y destino (por defecto inventario.ajuste.cuenta_stock).

    Envía POST JSON a traslados.store:
      { origen, destino, cantidad_origen, cantidad_destino, fecha, almacen_origen, almacen_destino }
    (origen/destino = CUENTAS.NOREG, TrasladoController@store) y espera 201 { dual, noregs, diferencia, message },
    422 { errors } o 409 { message } (producto bloqueado por otro usuario).
--}}
@extends('layouts.app')

@section('titulo', 'Traslados')

@php
    $almacenInicial = (string) ($almacen ?? config('inventario.ajuste.cuenta_stock', '20801'));
    $ruta = fn ($n) => \Illuminate\Support\Facades\Route::has($n);
    $urlTrasladar = $ruta('traslados.store') ? route('traslados.store') : url('/traslados');
    $urlCerrar = url()->previous() !== url()->current() ? url()->previous() : (auth()->user()?->rutaInicio() ?? url('/'));
    // Enlace "Ver registro" solo para quien puede abrir REGISTRO (ADMIN).
    $urlRegistro = $ruta('registros.show') && auth()->user()?->tieneRol('admin') ? route('registros.show', 999999999) : '';
@endphp

@section('contenido')
    <div id="traslados" class="movimientos traslados" data-trasladar="{{ $urlTrasladar }}" data-registro="{{ $urlRegistro }}" data-almacen="{{ $almacenInicial }}">
        <h1>Traslados entre almacenes</h1>

        <div class="panel" id="tras-mensaje" role="status" hidden></div>

        <form id="tras-form" novalidate>
            <div class="tras-bloques">
                @foreach (['origen' => 'Origen', 'destino' => 'Destino'] as $lado => $nombre)
                    <fieldset class="panel tras-bloque tras-{{ $lado }}" id="tras-{{ $lado }}" data-lado="{{ $lado }}">
                        <legend>{{ $nombre }}</legend>

                        <dl class="tras-almacen">
                            <dt>Almacén {{ strtolower($nombre) }}</dt>
                            <dd data-campo="almacen">{{ $almacenInicial }}</dd>
                        </dl>

                        <div class="filtros">
                            <label class="mov-ancho">Producto {{ strtolower($nombre) }}
                                <span class="mov-producto">
                                    <input type="search" data-campo="producto" autocomplete="off" enterkeyhint="search"
                                           placeholder="Código o descripción (varios con ;)">
                                    <button type="button" class="boton secundario" data-accion="buscar">Buscar producto</button>
                                </span>
                            </label>
                        </div>

                        <div class="filtros">
                            <label class="mov-ancho">Cuenta {{ strtolower($nombre) }}
                                <input type="text" data-campo="cuenta" readonly tabindex="-1" placeholder="—">
                            </label>
                            <label class="mov-angosto">Cantidad {{ strtolower($nombre) }}
                                <span class="tras-cantidad">
                                    <input type="number" data-campo="cantidad" min="0" step="any" inputmode="decimal" required>
                                    <span class="tras-unidad" data-campo="unidad">NIU</span>
                                </span>
                            </label>
                        </div>

                        <p class="suave mov-info" data-campo="info">Ningún producto seleccionado.</p>
                    </fieldset>
                @endforeach
            </div>

            <div class="panel tras-fecha">
                <div class="filtros">
                    <label class="mov-angosto">Fecha
                        <input type="date" id="tras-fecha" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
                    </label>
                </div>
            </div>

            <details class="panel tras-previa" id="tras-previa" hidden>
                <summary>Registros que se generarán</summary>
                <div class="tabla-scroll">
                    <table class="tabla-tarjetas">
                        <thead>
                        <tr><th>Detalle</th><th>Cuenta</th><th class="num">Cantidad</th><th class="num">PC</th><th class="num">Monto</th></tr>
                        </thead>
                        <tbody id="tras-lineas"></tbody>
                    </table>
                </div>
            </details>

            <div class="mov-pie">
                <span></span>
                <div class="acciones mov-acciones tras-acciones">
                    <button type="submit" class="boton" id="tras-trasladar">Trasladar</button>
                    <a class="boton secundario" id="tras-cerrar" href="{{ $urlCerrar }}">Cerrar</a>
                </div>
            </div>
        </form>
    </div>

    @include('partials.buscador', ['almacenes' => $almacenes ?? null])
    <script src="{{ asset('js/traslados.js') }}"></script>
@endsection
