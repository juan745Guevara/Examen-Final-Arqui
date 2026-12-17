@extends('layouts.app')

@section('titulo', 'Ajuste de stock')

@section('contenido')
    <h1>Ajuste de stock</h1>
    <p class="suave">
        Productos de la cuenta {{ $cuentaStock }}. Ingresa el stock contado físicamente: se registra la diferencia
        contra la cuenta {{ $contrapartida }} (Sobrante y faltante).
        <a href="{{ route('registros.index', ['sesion' => 3]) }}">Ver movimientos de almacén</a>
    </p>

    <div id="ajuste" data-buscar="{{ route('ajuste.productos') }}" data-registrar="{{ route('ajuste.store') }}">
        <div class="panel" id="mensaje" role="status" hidden></div>

        <div class="tabla-scroll lista-ajuste">
            <table class="tabla-tarjetas">
                <thead>
                <tr><th>Producto</th><th>Detalle</th><th class="num">Cantidad</th></tr>
                </thead>
                <tbody id="lista"></tbody>
            </table>
            <div class="vacio" id="lista-vacia">Busca un producto por código o descripción.</div>
        </div>

        <form id="form-buscar" class="fila-ajuste">
            <button class="boton" type="submit">Buscar</button>
            <input type="search" id="q" maxlength="100" placeholder="Código o descripción" autocomplete="off"
                   aria-label="Código o descripción del producto" autofocus>
        </form>

        <form id="form-ajuste">
            <p id="seleccionado" class="suave">Ningún producto seleccionado.</p>
            <label class="campo">Ajustar cantidad de stock (stock final contado)
                <input type="number" id="stock" min="0" step="any" inputmode="decimal" required disabled>
            </label>
            <div class="acciones">
                <button class="boton" type="submit" id="registrar" disabled>Registrar</button>
            </div>
        </form>
    </div>

    <script>
    (() => {
        const raiz = document.getElementById('ajuste');
        const lista = document.getElementById('lista');
        const listaVacia = document.getElementById('lista-vacia');
        const q = document.getElementById('q');
        const stock = document.getElementById('stock');
        const registrar = document.getElementById('registrar');
        const seleccionadoTxt = document.getElementById('seleccionado');
        const mensaje = document.getElementById('mensaje');
        const token = document.querySelector('meta[name="csrf-token"]').content;
        let seleccionado = null;

        const formato = n => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });

        function avisar(texto, tipo, enlace) {
            mensaje.className = `panel ${tipo}`;
            mensaje.textContent = texto;
            if (enlace) {
                const a = document.createElement('a');
                a.href = enlace; a.textContent = ' Ver registro';
                mensaje.append(a);
            }
            mensaje.hidden = false;
        }

        function seleccionar(p, fila) {
            seleccionado = p;
            lista.querySelectorAll('tr').forEach(tr => tr.classList.toggle('seleccionada', tr === fila));
            seleccionadoTxt.textContent = `${p.producto} — ${p.detalle} · stock actual ${formato(p.cantidad)} ${p.unidad ?? ''}`;
            stock.disabled = registrar.disabled = false;
            stock.value = '';
            stock.focus();
        }

        function celda(fila, texto, clase, titulo) {
            const td = fila.insertCell();
            td.textContent = texto;
            if (clase) td.className = clase;
            if (titulo) td.dataset.titulo = titulo;
            return td;
        }

        function pintar(productos) {
            lista.replaceChildren();
            productos.forEach(p => {
                const fila = lista.insertRow();
                fila.tabIndex = 0;
                fila.dataset.noreg = p.noreg;
                celda(fila, p.producto, 'principal');
                celda(fila, p.detalle, '', 'Detalle');
                celda(fila, formato(p.cantidad), 'num', 'Cantidad');
                fila.addEventListener('click', () => seleccionar(p, fila));
                fila.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); seleccionar(p, fila); } });
            });
            listaVacia.hidden = productos.length > 0;
            listaVacia.textContent = 'Sin resultados.';
            if (productos.length === 1) seleccionar(productos[0], lista.rows[0]);
        }

        async function buscar() {
            const texto = q.value.trim();
            if (!texto) { q.focus(); return; }
            seleccionado = null;
            stock.disabled = registrar.disabled = true;
            seleccionadoTxt.textContent = 'Ningún producto seleccionado.';

            const r = await fetch(`${raiz.dataset.buscar}?q=${encodeURIComponent(texto)}`, { headers: { Accept: 'application/json' } });
            if (!r.ok) { avisar('No se pudo buscar productos.', 'errores'); return; }
            pintar(await r.json());
        }

        document.getElementById('form-buscar').addEventListener('submit', e => { e.preventDefault(); buscar(); });

        document.getElementById('form-ajuste').addEventListener('submit', async e => {
            e.preventDefault();
            if (!seleccionado) return;
            registrar.disabled = true;
            try {
                const r = await fetch(raiz.dataset.registrar, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ producto: seleccionado.noreg, stock: stock.value }),
                });
                const datos = await r.json().catch(() => ({}));

                if (r.status === 201) {
                    seleccionado.cantidad = datos.stock_nuevo;
                    const fila = lista.querySelector(`tr[data-noreg="${seleccionado.noreg}"]`);
                    if (fila) fila.cells[2].textContent = formato(datos.stock_nuevo);
                    seleccionadoTxt.textContent = `${seleccionado.producto} — ${seleccionado.detalle} · stock actual ${formato(datos.stock_nuevo)} ${seleccionado.unidad ?? ''}`;
                    avisar(`${datos.message} DUAL ${datos.dual}.`, 'exito', datos.url);
                    stock.value = '';
                } else if (r.status === 419) {
                    avisar('La sesión expiró. Recarga la página.', 'errores');
                } else {
                    const errores = datos.errors ? Object.values(datos.errors).flat().join(' ') : (datos.message || 'No se pudo registrar el ajuste.');
                    avisar(errores, 'errores');
                }
            } catch {
                avisar('Error de conexión. Verifica la red e inténtalo de nuevo.', 'errores');
            } finally {
                registrar.disabled = !seleccionado;
            }
        });
    })();
    </script>
@endsection
