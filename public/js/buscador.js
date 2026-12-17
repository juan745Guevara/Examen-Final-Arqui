/*
 * Buscador modal de productos (partials/buscador.blade.php).
 * API: Buscador.abrir({ almacen, fijarAlmacen, q }) → Promise<producto|null>
 */
window.Buscador = (() => {
    const modal = document.getElementById('buscador-productos');
    if (!modal) return null;

    const selAlmacen = document.getElementById('buscador-almacen');
    const form = document.getElementById('buscador-form');
    const q = document.getElementById('buscador-q');
    const lista = document.getElementById('buscador-lista');
    const vacio = document.getElementById('buscador-vacio');
    const mensaje = document.getElementById('buscador-mensaje');
    const btnAceptar = modal.querySelector('[data-accion="aceptar"]');

    let resultados = [];
    let indice = -1;
    let resolver = null;
    let peticion = null;

    const formato = (n, dec = 4) => (n === null || n === undefined || n === '' || isNaN(n))
        ? '' : Number(n).toLocaleString('es-PE', { maximumFractionDigits: dec });

    // Acepta las claves que devuelva el backend (mayúsculas, minúsculas o alias usados en otras rutas).
    const campo = (o, ...claves) => {
        for (const c of claves) if (o[c] !== undefined && o[c] !== null) return o[c];
        return null;
    };
    // almacen.buscar devuelve { noreg, detalle, codigo (PRODUCTO o LINK), unidad, stock, costo }.
    const normalizar = o => {
        const link = String(campo(o, 'link', 'LINK', 'cuenta') ?? '');
        const producto = String(campo(o, 'producto', 'PRODUCTO', 'codigo') ?? '');
        const noreg = campo(o, 'noreg', 'NOREG');
        const pc = Number(campo(o, 'pc', 'PC', 'costo') ?? campo(o, 'pv', 'PV', 'pu') ?? 0);
        return {
            id: String(noreg ?? link), // identificador que espera el backend (CUENTAS.NOREG)
            noreg: noreg === null ? null : Number(noreg),
            link,
            producto,
            codigo: link || producto, // lo que se muestra como "Código"/"Cuenta"
            detalle: String(campo(o, 'detalle', 'DETALLE', 'descripcion') ?? '').trim(),
            pu: Number(campo(o, 'pu', 'PU', 'pv', 'PV', 'precio') ?? pc),
            pc,
            stock: Number(campo(o, 'cantidad', 'CANTIDAD', 'stock') ?? 0),
            unidad: String(campo(o, 'unidad', 'UNIDAD') ?? '').trim(),
        };
    };

    // "ajinomen; ;Gallina " → "ajinomen;Gallina"
    const terminos = texto => texto.split(';').map(t => t.trim()).filter(Boolean).join(';');

    // Sin productos.buscar, el backend acepta un solo término: se envía el más largo
    // y el resto se filtra aquí (sin distinguir mayúsculas ni tildes, como CONTAINING).
    const filtraEnServidor = modal.dataset.filtraAlmacen === '1';
    const LIMITE_SERVIDOR = 15;
    const plano = t => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const cumple = (p, lista) => lista.every(t => {
        const x = plano(t);
        return plano(p.detalle).includes(x) || plano(p.producto) === x || plano(p.link) === x;
    });

    function avisar(texto, tipo = 'errores') {
        mensaje.className = `panel ${tipo}`;
        mensaje.textContent = texto;
        mensaje.hidden = !texto;
    }

    function seleccionar(i, enfocar = false) {
        indice = i;
        [...lista.rows].forEach((tr, k) => {
            tr.classList.toggle('seleccionada', k === i);
            tr.setAttribute('aria-selected', k === i ? 'true' : 'false');
        });
        btnAceptar.disabled = i < 0;
        if (i >= 0 && enfocar) lista.rows[i].focus();
    }

    function celda(fila, texto, clase, titulo) {
        const td = fila.insertCell();
        td.textContent = texto;
        if (clase) td.className = clase;
        if (titulo) td.dataset.titulo = titulo;
    }

    function pintar(productos) {
        resultados = productos;
        lista.replaceChildren();
        productos.forEach((p, i) => {
            const fila = lista.insertRow();
            fila.tabIndex = 0;
            fila.setAttribute('role', 'option');
            celda(fila, p.detalle || p.producto || p.link, 'principal');
            celda(fila, formato(p.pu), 'num', 'PU');
            celda(fila, formato(p.stock), 'num' + (p.stock < 0 ? ' negativo' : p.stock === 0 ? ' suave' : ''), 'Stock');
            celda(fila, p.unidad, '', 'Unidad');
            fila.addEventListener('click', () => seleccionar(i));
            fila.addEventListener('dblclick', () => { seleccionar(i); aceptar(); });
        });
        vacio.hidden = productos.length > 0;
        vacio.textContent = 'Sin resultados para esos términos en este almacén.';
        seleccionar(productos.length ? 0 : -1);
    }

    async function buscar() {
        const texto = terminos(q.value);
        q.value = texto;
        if (!texto) { q.focus(); return; }
        if (!selAlmacen.value) { avisar('Elige un almacén.'); return; }

        peticion?.abort();
        peticion = new AbortController();
        avisar('');
        modal.setAttribute('aria-busy', 'true');
        vacio.hidden = false;
        vacio.textContent = 'Buscando…';
        lista.replaceChildren();
        seleccionar(-1);

        try {
            const partes = texto.split(";");
            const enviado = filtraEnServidor ? texto : partes.reduce((a, b) => (b.length > a.length ? b : a));
            const url = `${modal.dataset.buscar}?almacen=${encodeURIComponent(selAlmacen.value)}&q=${encodeURIComponent(enviado)}`;
            const r = await fetch(url, { headers: { Accept: 'application/json' }, signal: peticion.signal });
            if (r.status === 401 || r.status === 419) { avisar('La sesión expiró. Recarga la página.'); vacio.textContent = ''; return; }
            const datos = await r.json().catch(() => null);
            if (!r.ok || datos === null) {
                const error = datos?.errors ? Object.values(datos.errors).flat().join(' ') : (datos?.message || 'No se pudo buscar productos.');
                avisar(error);
                vacio.textContent = '';
                return;
            }
            const filas = (Array.isArray(datos) ? datos : (datos.data ?? datos.productos ?? [])).map(normalizar);
            pintar(filtraEnServidor ? filas : filas.filter(p => cumple(p, partes)));
            if (!filtraEnServidor && filas.length >= LIMITE_SERVIDOR) {
                avisar(`Se revisaron solo las primeras ${LIMITE_SERVIDOR} coincidencias de "${enviado}". Si no ves el producto, escribe un término más específico.`, 'aviso');
            }
            if (resultados.length) lista.rows[0].focus(); else q.focus();
        } catch (e) {
            if (e.name === 'AbortError') return;
            avisar('Error de conexión. Verifica la red e inténtalo de nuevo.');
            vacio.textContent = '';
        } finally {
            modal.removeAttribute('aria-busy');
        }
    }

    function limpiar() {
        peticion?.abort();
        q.value = '';
        lista.replaceChildren();
        resultados = [];
        seleccionar(-1);
        avisar('');
        vacio.hidden = false;
        vacio.textContent = 'Escribe uno o más términos y pulsa Buscar.';
        q.focus();
    }

    function cerrar(producto) {
        peticion?.abort();
        if (modal.open) modal.close();
        const r = resolver;
        resolver = null;
        r?.(producto);
    }

    function aceptar() {
        if (indice < 0) return;
        const opcion = selAlmacen.selectedOptions[0];
        const producto = {
            ...resultados[indice],
            almacen: selAlmacen.value,
            almacenDetalle: opcion ? opcion.textContent.replace(selAlmacen.value, '').trim() : '',
        };
        modal.dispatchEvent(new CustomEvent('buscador:aceptar', { detail: producto }));
        cerrar(producto);
    }

    function abrir({ almacen = null, fijarAlmacen = false, q: texto = '' } = {}) {
        if (resolver) cerrar(null);
        if (almacen && [...selAlmacen.options].some(o => o.value === String(almacen))) selAlmacen.value = String(almacen);
        selAlmacen.disabled = !!fijarAlmacen;
        limpiar();
        q.value = texto;
        modal.showModal();
        q.focus();
        if (terminos(texto)) buscar();
        return new Promise(r => { resolver = r; });
    }

    // Eventos
    form.addEventListener('submit', e => { e.preventDefault(); buscar(); });
    selAlmacen.addEventListener('change', () => { if (terminos(q.value)) buscar(); });
    modal.addEventListener('click', e => {
        const accion = e.target.closest('[data-accion]')?.dataset.accion;
        if (accion === 'limpiar') limpiar();
        else if (accion === 'aceptar') aceptar();
        else if (accion === 'cancelar') cerrar(null);
        else if (e.target === modal) cerrar(null); // clic en el fondo
    });
    modal.addEventListener('cancel', e => { e.preventDefault(); cerrar(null); }); // tecla Esc
    lista.addEventListener('keydown', e => {
        if (!resultados.length) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); seleccionar(Math.min(indice + 1, resultados.length - 1), true); }
        else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (indice <= 0) { seleccionar(0); q.focus(); } else seleccionar(indice - 1, true);
        }
        else if (e.key === 'Enter') { e.preventDefault(); aceptar(); }
    });
    q.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' && resultados.length) { e.preventDefault(); seleccionar(Math.max(indice, 0), true); }
    });

    // Almacenes desde el backend (si la ruta existe y la vista no los pasó).
    if (modal.dataset.almacenes) {
        fetch(modal.dataset.almacenes, { headers: { Accept: 'application/json' } })
            .then(r => r.ok ? r.json() : null)
            .then(datos => {
                const filas = Array.isArray(datos) ? datos : (datos?.data ?? []);
                if (!filas.length) return;
                const actual = selAlmacen.value;
                selAlmacen.replaceChildren(...filas.map(a => {
                    const link = String(campo(a, 'link', 'LINK') ?? '');
                    return new Option(`${link} ${String(campo(a, 'detalle', 'DETALLE') ?? '').trim()}`, link);
                }));
                if ([...selAlmacen.options].some(o => o.value === actual)) selAlmacen.value = actual;
            })
            .catch(() => {});
    }

    return { abrir, cerrar: () => cerrar(null) };
})();
