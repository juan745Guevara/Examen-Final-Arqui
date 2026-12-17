@extends('layouts.app')

@section('titulo', 'Movimiento de almacén')

@section('contenido')
    <h1>Nuevo movimiento de almacén</h1>
    <p class="suave">
        Se graba en REGISTRO con la fecha de hoy, igual que el sistema actual.
        <a href="{{ route('registros.index', ['sesion' => 3]) }}">Ver movimientos de almacén</a>
    </p>

    <form method="post" action="{{ route('almacen.store') }}" id="form-almacen">
        @csrf

        <fieldset class="opciones">
            <legend>Tipo de movimiento</legend>
            @foreach ($tipos as $tipo)
                <label>
                    <input type="radio" name="tipo" value="{{ $tipo->value }}" required
                           @checked(old('tipo', 'salida') === $tipo->value)>
                    {{ $tipo->etiqueta() }}
                </label>
            @endforeach
        </fieldset>

        <label class="campo">Usuario responsable
            <input type="text" name="usuario" value="{{ old('usuario', $usuario) }}" maxlength="32" required
                   autocomplete="username" autocapitalize="characters">
        </label>

        <div class="buscador">
            <input type="search" id="buscar-producto" placeholder="Buscar producto o escanear código de barras"
                   autocomplete="off" aria-label="Buscar producto" data-url="{{ route('almacen.buscar') }}">
            <ul class="resultados" id="resultados" aria-live="polite"></ul>
        </div>

        <div class="tabla-scroll">
            <table class="tabla-tarjetas items">
                <thead>
                <tr><th>Producto</th><th class="num">Stock actual</th><th class="num">Cantidad</th><th></th></tr>
                </thead>
                <tbody id="items">
                @foreach (old('items', []) as $i => $item)
                    <tr data-noreg="{{ $item['producto'] ?? '' }}">
                        <td class="principal">
                            <input type="hidden" name="items[{{ $i }}][producto]" value="{{ $item['producto'] ?? '' }}">
                            <input type="hidden" name="items[{{ $i }}][detalle]" value="{{ $item['detalle'] ?? '' }}">
                            <input type="hidden" name="items[{{ $i }}][stock]" value="{{ $item['stock'] ?? '' }}">
                            {{ $item['detalle'] ?? 'Producto '.($item['producto'] ?? '') }}
                        </td>
                        <td data-titulo="Stock actual" class="num">{{ $item['stock'] ?? '' }}</td>
                        <td data-titulo="Cantidad" class="num">
                            <input type="number" name="items[{{ $i }}][cantidad]" value="{{ $item['cantidad'] ?? '' }}"
                                   min="0.0001" step="any" inputmode="decimal" required>
                        </td>
                        <td><button type="button" class="quitar" aria-label="Quitar">✕</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="vacio" id="sin-items" @if (old('items')) hidden @endif>Busca y agrega productos.</div>
        </div>

        <div class="acciones">
            <button class="boton" type="submit">Registrar movimiento</button>
            <a class="boton secundario" href="{{ route('almacen.create') }}">Limpiar</a>
        </div>
    </form>

    <script>
    (() => {
        const buscador = document.getElementById('buscar-producto');
        const resultados = document.getElementById('resultados');
        const cuerpo = document.getElementById('items');
        const vacio = document.getElementById('sin-items');
        let contador = cuerpo.rows.length;
        let temporizador = null;
        let ultimaLista = [];

        const formato = n => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });

        function actualizarVacio() { vacio.hidden = cuerpo.rows.length > 0; }

        function oculto(nombre, valor) {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = nombre; input.value = valor;
            return input;
        }

        function agregar(p) {
            const existente = cuerpo.querySelector(`tr[data-noreg="${p.noreg}"] input[type=number]`);
            if (existente) { existente.focus(); existente.select(); return; }

            const i = contador++;
            const fila = cuerpo.insertRow();
            fila.dataset.noreg = p.noreg;

            const celdaProducto = fila.insertCell();
            celdaProducto.className = 'principal';
            celdaProducto.append(
                oculto(`items[${i}][producto]`, p.noreg),
                oculto(`items[${i}][detalle]`, p.detalle),
                oculto(`items[${i}][stock]`, formato(p.stock)),
                document.createTextNode(p.detalle),
            );
            const codigo = document.createElement('div');
            codigo.className = 'suave';
            codigo.textContent = `${p.codigo ?? ''} ${p.unidad ?? ''}`;
            celdaProducto.append(codigo);

            const celdaStock = fila.insertCell();
            celdaStock.className = 'num'; celdaStock.dataset.titulo = 'Stock actual';
            celdaStock.textContent = formato(p.stock);

            const celdaCantidad = fila.insertCell();
            celdaCantidad.className = 'num'; celdaCantidad.dataset.titulo = 'Cantidad';
            const cantidad = document.createElement('input');
            Object.assign(cantidad, { type: 'number', name: `items[${i}][cantidad]`, min: '0.0001', step: 'any', required: true, value: 1 });
            cantidad.inputMode = 'decimal';
            celdaCantidad.append(cantidad);

            const celdaQuitar = fila.insertCell();
            const quitar = document.createElement('button');
            Object.assign(quitar, { type: 'button', className: 'quitar', textContent: '✕' });
            quitar.setAttribute('aria-label', 'Quitar');
            celdaQuitar.append(quitar);

            resultados.replaceChildren();
            buscador.value = '';
            actualizarVacio();
            cantidad.focus(); cantidad.select();
        }

        async function buscar() {
            const q = buscador.value.trim();
            if (q.length < 2) { resultados.replaceChildren(); ultimaLista = []; return; }

            const respuesta = await fetch(`${buscador.dataset.url}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
            if (!respuesta.ok) return;
            ultimaLista = await respuesta.json();

            resultados.replaceChildren(...ultimaLista.map(p => {
                const li = document.createElement('li');
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.textContent = `${p.detalle} — ${p.codigo ?? ''} · stock ${formato(p.stock)}`;
                boton.addEventListener('click', () => agregar(p));
                li.append(boton);
                return li;
            }));

            if (!ultimaLista.length) {
                const li = document.createElement('li');
                li.className = 'vacio';
                li.textContent = 'Sin resultados';
                resultados.append(li);
            }
        }

        buscador.addEventListener('input', () => { clearTimeout(temporizador); temporizador = setTimeout(buscar, 250); });

        // Lector de código de barras: escribe el código y pulsa Enter.
        buscador.addEventListener('keydown', async e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            clearTimeout(temporizador);
            await buscar();
            const q = buscador.value.trim();
            const exacto = ultimaLista.filter(p => p.codigo === q);
            if (exacto.length === 1) agregar(exacto[0]);
            else if (ultimaLista.length === 1) agregar(ultimaLista[0]);
        });

        cuerpo.addEventListener('click', e => {
            if (e.target.closest('.quitar')) { e.target.closest('tr').remove(); actualizarVacio(); }
        });

        document.getElementById('form-almacen').addEventListener('submit', e => {
            if (!cuerpo.rows.length) { e.preventDefault(); buscador.focus(); alert('Agrega al menos un producto.'); }
        });
    })();
    </script>
@endsection
