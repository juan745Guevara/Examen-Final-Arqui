{{--
    Buscador modal de productos (equivalente a "Busca Producto" del legacy, docs/legacy/Buscador.jpg).

    Uso en cualquier vista (Entradas/Salidas, Traslados…):

        @include('partials.buscador', ['almacenes' => $almacenes ?? null])

        <button type="button" class="boton secundario" id="btn-buscar">Buscar producto</button>
        <script>
        document.getElementById('btn-buscar').addEventListener('click', async () => {
            const p = await Buscador.abrir({ almacen: '20801', q: 'ajinomen' });
            if (p) { ... p.link, p.detalle, p.pu, p.pc, p.stock, p.unidad, p.almacen, p.almacenDetalle ... }
        });
        </script>

    Opciones de Buscador.abrir(): almacen (LINK preseleccionado), fijarAlmacen (true = no se puede cambiar),
    q (texto inicial). Devuelve una Promise con el producto elegido o null si se cancela.
    También emite el evento "buscador:aceptar" (detail = producto) sobre #buscador-productos.

    $almacenes (opcional): colección/array de { LINK, DETALLE } o [LINK => DETALLE]. Si no se pasa,
    se cargan desde la ruta "almacenes" (si existe) y, mientras tanto, se ofrece el almacén por defecto.

    Consume GET productos.buscar?almacen=<LINK>&q=<términos separados por ;> → JSON si la ruta existe.
    Si no, usa almacen.buscar?q=<término> (AlmacenController@buscar: un solo término, sin filtro de almacén,
    máx. 15 filas, JSON [{noreg, detalle, codigo, unidad, stock, costo}]): el JS envía el término más largo
    y filtra en el navegador los demás términos separados por ";".
--}}
@once
@php
    $opcionesAlmacen = collect($almacenes ?? [])
        ->map(function ($a, $clave) {
            if (is_array($a) || is_object($a)) {
                $a = (array) $a;
                return ['link' => (string) ($a['LINK'] ?? $a['link'] ?? $clave), 'detalle' => (string) ($a['DETALLE'] ?? $a['detalle'] ?? '')];
            }
            return ['link' => (string) $clave, 'detalle' => (string) $a];
        })
        ->values();

    if ($opcionesAlmacen->isEmpty()) {
        $opcionesAlmacen = collect([['link' => (string) config('inventario.ajuste.cuenta_stock', '20801'), 'detalle' => 'Market Campo Verde']]);
    }

    $filtraAlmacen = \Illuminate\Support\Facades\Route::has('productos.buscar');
    $urlBuscar = $filtraAlmacen ? route('productos.buscar')
        : (\Illuminate\Support\Facades\Route::has('almacen.buscar') ? route('almacen.buscar') : url('/productos/buscar'));
    $urlAlmacenes = collect(['almacenes', 'almacenes.index'])->first(fn ($r) => \Illuminate\Support\Facades\Route::has($r));
    $urlAlmacenes = $urlAlmacenes && empty($almacenes) ? route($urlAlmacenes) : '';
@endphp

<dialog id="buscador-productos" class="modal-buscador" aria-labelledby="buscador-titulo"
        data-buscar="{{ $urlBuscar }}" data-almacenes="{{ $urlAlmacenes }}"
        data-filtra-almacen="{{ $filtraAlmacen ? '1' : '0' }}">
<div class="modal-cuerpo">
    <div class="modal-cabecera">
        <h2 id="buscador-titulo">Busca producto</h2>
        <button type="button" class="modal-cerrar" data-accion="cancelar" aria-label="Cerrar buscador">&times;</button>
    </div>

    <div class="filtros modal-almacen">
        <label>Almacén / Sucursal
            <select id="buscador-almacen">
                @foreach ($opcionesAlmacen as $op)
                    <option value="{{ $op['link'] }}">{{ $op['link'] }} {{ $op['detalle'] }}</option>
                @endforeach
            </select>
        </label>
        @unless ($filtraAlmacen)
            <p class="suave modal-nota">La búsqueda incluye los productos de todos los almacenes.</p>
        @endunless
    </div>

    <form id="buscador-form" class="filtros modal-busqueda" role="search">
        <label><span>Buscar (separa varios términos con <b>;</b>)</span>
            <input type="search" id="buscador-q" maxlength="100" autocomplete="off" enterkeyhint="search"
                   placeholder="ej.: ajinomen;Gallina">
        </label>
        <button type="submit" class="boton">Buscar</button>
    </form>

    <div class="panel" id="buscador-mensaje" role="status" hidden></div>

    <div class="tabla-scroll modal-resultados">
        <table class="tabla-tarjetas">
            <thead>
            <tr><th>Descripción</th><th class="num">PU</th><th class="num">Stock</th><th>Unidad</th></tr>
            </thead>
            <tbody id="buscador-lista"></tbody>
        </table>
        <div class="vacio" id="buscador-vacio">Escribe uno o más términos y pulsa Buscar.</div>
    </div>

    <p class="suave modal-ayuda">Toca un producto para seleccionarlo; doble toque o Enter para aceptar.</p>

    <div class="acciones modal-acciones">
        <button type="button" class="boton secundario" data-accion="limpiar">Limpiar</button>
        <button type="button" class="boton" data-accion="aceptar" disabled>Aceptar</button>
        <button type="button" class="boton secundario" data-accion="cancelar">Cancelar</button>
    </div>
</div>
</dialog>

<script src="{{ asset('js/buscador.js') }}"></script>
@endonce
