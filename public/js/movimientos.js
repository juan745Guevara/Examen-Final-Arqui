/*
 * Entradas y Salidas de productos (movimientos/create.blade.php).
 * Usa el buscador modal (public/js/buscador.js) y envía el documento por POST JSON a movimientos.store.
 */
(() => {
    const raiz = document.getElementById('movimientos');
    if (!raiz) return;

    const $ = id => document.getElementById(id);
    const titulo = $('mov-titulo');
    const mensaje = $('mov-mensaje');
    const documento = $('mov-documento');
    const fecha = $('mov-fecha');
    const turno = $('mov-turno');
    const movimiento = $('mov-movimiento');
    const detalle = $('mov-detalle');
    const producto = $('mov-producto');
    const productoInfo = $('mov-producto-info');
    const cantidad = $('mov-cantidad');
    const btnEliminar = $('mov-eliminar');
    const btnRegistrar = $('mov-registrar');
    const cuerpo = $('mov-items');
    const vacio = $('mov-vacio');
    const total = $('mov-total');
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const permiteNegativo = raiz.dataset.stockNegativo === '1';

    let items = [];          // { id (NOREG), codigo, producto, detalle, unidad, stock, pu, cantidad }
    let seleccionado = null; // producto elegido en el buscador, aún no agregado
    let filaActiva = -1;     // ítem marcado para "Eliminar"
    let enviando = false;

    const tipo = () => document.querySelector('input[name="tipo"]:checked')?.value ?? 'salida';
    const redondear = n => Math.round(n * 1e5) / 1e5;
    const dinero = n => Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 5 });
    const numero = n => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });
    const nombreMovimiento = () => movimiento.selectedOptions[0]?.textContent.trim() ?? '';
    const textoMovimiento = () => `${nombreMovimiento()} ${detalle.value.trim()}`.trim();

    function avisar(texto, tipoAviso = 'errores', enlace = null) {
        mensaje.className = `panel ${tipoAviso}`;
        mensaje.textContent = texto;
        if (enlace) {
            const a = document.createElement('a');
            a.href = enlace; a.textContent = ' Ver registro';
            mensaje.append(a);
        }
        mensaje.hidden = !texto;
        if (texto) mensaje.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /* ---------- Cabecera ---------- */

    function aplicarTipo() {
        const t = tipo();
        titulo.textContent = t === 'salida' ? 'Salida de productos' : 'Entrada de productos';
        raiz.classList.toggle('es-entrada', t === 'entrada');
        // Si los tipos traen naturaleza, se muestran solo los que corresponden.
        let primeraVisible = null;
        [...movimiento.options].forEach(o => {
            const visible = !o.dataset.naturaleza || o.dataset.naturaleza === t;
            o.hidden = o.disabled = !visible;
            if (visible && !primeraVisible) primeraVisible = o;
        });
        if (movimiento.selectedOptions[0]?.disabled && primeraVisible) movimiento.value = primeraVisible.value;
        pintar();
    }

    document.querySelectorAll('input[name="tipo"]').forEach(r => r.addEventListener('change', aplicarTipo));
    movimiento.addEventListener('change', pintar);
    detalle.addEventListener('input', pintar);
    $('mov-cabecera').addEventListener('submit', e => { e.preventDefault(); producto.focus(); });

    /* ---------- Producto y cantidad ---------- */

    function mostrarSeleccionado() {
        if (!seleccionado) { productoInfo.textContent = 'Ningún producto seleccionado.'; return; }
        const p = seleccionado;
        productoInfo.textContent = `${p.codigo} · stock ${numero(p.stock)} ${p.unidad} · PU ${dinero(p.pu)}`;
    }

    async function abrirBuscador() {
        if (!window.Buscador) { avisar('No se pudo cargar el buscador de productos.'); return; }
        const p = await Buscador.abrir({ almacen: raiz.dataset.almacen, q: seleccionado ? '' : producto.value });
        if (!p) { producto.focus(); return; }
        raiz.dataset.almacen = p.almacen; // la siguiente búsqueda abre en el mismo almacén
        seleccionado = {
            id: p.id,
            codigo: p.codigo,
            producto: p.producto,
            detalle: p.detalle,
            unidad: p.unidad || 'NIU',
            stock: p.stock,
            pu: p.pc || p.pu, // costo del producto (PC); si el backend no lo envía, PV
        };
        producto.value = [p.producto, p.detalle].filter(Boolean).join(' ');
        mostrarSeleccionado();
        cantidad.focus();
        cantidad.select();
    }

    $('mov-abrir-buscador').addEventListener('click', abrirBuscador);
    producto.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); abrirBuscador(); } });
    producto.addEventListener('input', () => { if (seleccionado) { seleccionado = null; mostrarSeleccionado(); } });

    // Cantidad acumulada de un producto en la lista (para validar stock en salidas).
    const enLista = id => items.filter(i => i.id === id).reduce((s, i) => s + i.cantidad, 0);

    function excedeStock(item, adicional) {
        return tipo() === 'salida' && enLista(item.id) + adicional > item.stock;
    }

    $('mov-item').addEventListener('submit', e => {
        e.preventDefault();
        if (!seleccionado) { abrirBuscador(); return; }
        const n = Number(cantidad.value);
        if (!(n > 0)) { avisar('Ingresa una cantidad mayor que cero.'); cantidad.focus(); return; }

        if (excedeStock(seleccionado, n)) {
            const disponible = seleccionado.stock - enLista(seleccionado.id);
            const texto = `Stock insuficiente: quedan ${numero(Math.max(disponible, 0))} ${seleccionado.unidad} de ${seleccionado.detalle}.`;
            if (!permiteNegativo) { avisar(texto); cantidad.focus(); return; }
            avisar(texto + ' Se agregó de todos modos.', 'aviso');
        } else {
            avisar('');
        }

        const existente = items.find(i => i.id === seleccionado.id);
        if (existente) existente.cantidad = redondear(existente.cantidad + n);
        else items.push({ ...seleccionado, cantidad: n });

        filaActiva = items.findIndex(i => i.id === seleccionado.id);
        seleccionado = null;
        producto.value = '';
        cantidad.value = '';
        mostrarSeleccionado();
        pintar();
        producto.focus();
    });

    /* ---------- Lista de ítems ---------- */

    function celda(fila, texto, clase, tituloCelda) {
        const td = fila.insertCell();
        td.textContent = texto;
        if (clase) td.className = clase;
        if (tituloCelda) td.dataset.titulo = tituloCelda;
        return td;
    }

    function pintar() {
        cuerpo.replaceChildren();
        const mov = textoMovimiento();
        let suma = 0;
        items.forEach((it, i) => {
            const subtotal = redondear(it.cantidad * it.pu);
            suma += subtotal;
            const fila = cuerpo.insertRow();
            fila.tabIndex = 0;
            fila.classList.toggle('seleccionada', i === filaActiva);
            fila.setAttribute('aria-selected', i === filaActiva ? 'true' : 'false');
            // Orden del legacy; en celular el CSS sube el producto al inicio de la tarjeta.
            celda(fila, it.codigo, 'mov-col-codigo', 'Código');
            celda(fila, mov, 'mov-col-mov', 'Movimiento');
            celda(fila, `${numero(it.cantidad)} ${it.unidad}`, 'num' + (it.cantidad > it.stock && tipo() === 'salida' ? ' negativo' : ''), 'Cantidad');
            celda(fila, [it.producto !== it.codigo ? it.producto : '', it.detalle].filter(Boolean).join(' '), 'principal mov-col-producto', 'Producto');
            celda(fila, dinero(it.pu), 'num', 'PU');
            celda(fila, dinero(subtotal), 'num mov-subtotal', 'Sub_Total');
            const quitar = document.createElement('button');
            Object.assign(quitar, { type: 'button', className: 'quitar', textContent: '✕', title: 'Quitar' });
            quitar.setAttribute('aria-label', `Quitar ${it.detalle}`);
            quitar.dataset.indice = i;
            fila.insertCell().append(quitar);
            fila.dataset.indice = i;
        });
        total.textContent = dinero(redondear(suma));
        vacio.hidden = items.length > 0;
        btnEliminar.disabled = filaActiva < 0 || filaActiva >= items.length;
        btnRegistrar.disabled = items.length === 0 || enviando;
    }

    function quitarItem(i) {
        items.splice(i, 1);
        filaActiva = Math.min(filaActiva, items.length - 1);
        if (!items.length) filaActiva = -1;
        pintar();
    }

    cuerpo.addEventListener('click', e => {
        const boton = e.target.closest('.quitar');
        if (boton) { quitarItem(Number(boton.dataset.indice)); return; }
        const fila = e.target.closest('tr');
        if (fila) { filaActiva = Number(fila.dataset.indice); pintar(); cuerpo.rows[filaActiva]?.focus(); }
    });
    cuerpo.addEventListener('keydown', e => {
        const fila = e.target.closest('tr');
        if (!fila) return;
        const i = Number(fila.dataset.indice);
        if (e.key === 'Delete') { e.preventDefault(); quitarItem(i); cuerpo.rows[Math.max(filaActiva, 0)]?.focus(); }
        else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); filaActiva = i; pintar(); cuerpo.rows[i]?.focus(); }
    });
    btnEliminar.addEventListener('click', () => { if (filaActiva >= 0) quitarItem(filaActiva); });

    function borrarTodo(preguntar = true) {
        if (preguntar && items.length && !confirm('¿Borrar todos los productos del documento?')) return;
        items = [];
        filaActiva = -1;
        seleccionado = null;
        producto.value = '';
        cantidad.value = '';
        mostrarSeleccionado();
        pintar();
    }

    $('mov-borrar').addEventListener('click', () => { borrarTodo(); avisar(''); producto.focus(); });
    $('mov-cancelar').addEventListener('click', e => {
        if (items.length && !confirm('Hay productos sin registrar. ¿Salir de todos modos?')) e.preventDefault();
        else items = []; // evita el aviso de beforeunload
    });
    window.addEventListener('beforeunload', e => { if (items.length && !enviando) e.preventDefault(); });

    /* ---------- Registrar ---------- */

    function validar() {
        if (!documento.value.trim()) return [documento, 'Ingresa el Nº de documento.'];
        if (!/^[\p{L}\p{N}\-\/]+$/u.test(documento.value.trim())) return [documento, 'El Nº de documento solo admite letras, números, "-" y "/".'];
        if (!fecha.value) return [fecha, 'Ingresa la fecha.'];
        if (fecha.max && fecha.value > fecha.max) return [fecha, 'La fecha no puede ser posterior a hoy.'];
        if (!movimiento.value) return [movimiento, 'Elige el detalle del movimiento.'];
        if (!items.length) return [producto, 'Agrega al menos un producto.'];
        if (tipo() === 'salida' && !permiteNegativo) {
            const malo = items.find(i => i.cantidad > i.stock);
            if (malo) return [producto, `Stock insuficiente de ${malo.detalle} (stock ${numero(malo.stock)}).`];
        }
        return null;
    }

    btnRegistrar.addEventListener('click', async () => {
        const error = validar();
        if (error) { avisar(error[1]); error[0].focus(); return; }

        // Formato de MovimientoController@store. El turno se envía como dato informativo (el backend graba TURNO fijo).
        const datos = {
            sentido: tipo(),
            tipo: movimiento.value,
            glosa: detalle.value.trim(),
            documento: documento.value.trim(),
            fecha: fecha.value,
            turno: Number(turno.value),
            items: items.map(i => ({ producto: Number(i.id), cantidad: i.cantidad })),
        };

        enviando = true;
        btnRegistrar.disabled = true;
        btnRegistrar.textContent = 'Registrando…';
        try {
            const r = await fetch(raiz.dataset.registrar, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(datos),
            });
            const resp = await r.json().catch(() => ({}));

            if (r.ok && !r.redirected && (r.status === 201 || resp.dual)) {
                const doc = datos.documento;
                // Casilla "Imprimir al registrar" (como formSalidas.jpg): imprime el documento antes de limpiarlo.
                if (document.getElementById('mov-imprimir-al-registrar')?.checked) window.print();
                borrarTodo(false);
                documento.value = '';
                const primera = resp.noregs?.[0];
                const enlace = resp.url || (primera && raiz.dataset.registro ? raiz.dataset.registro.replace('999999999', primera) : null);
                const totalTxt = resp.total !== undefined ? ` Total ${dinero(resp.total)}.` : '';
                avisar(`${resp.message || 'Documento registrado.'} Doc Nº ${doc}${resp.dual ? ` · DUAL ${resp.dual}` : ''}.${totalTxt}`, 'exito', enlace);
                documento.focus();
            } else if (r.ok) {
                avisar('Respuesta inesperada del servidor: puede que la sesión haya expirado. Recarga la página y revisa si el documento se registró.');
            } else if (r.status === 419 || r.status === 401) {
                avisar('La sesión expiró. Recarga la página e inicia sesión (los productos se perderán).');
            } else if (r.status === 403) {
                avisar('Tu usuario no tiene permiso para registrar movimientos.');
            } else {
                avisar(resp.errors ? Object.values(resp.errors).flat().join(' ') : (resp.message || 'No se pudo registrar el documento.'));
            }
        } catch {
            avisar('Error de conexión. Verifica la red e inténtalo de nuevo; los productos siguen en la lista.');
        } finally {
            enviando = false;
            btnRegistrar.textContent = 'Registrar';
            pintar();
        }
    });

    /* ---------- Tipos de movimiento desde movimientos.tipos ---------- */

    async function cargarTipos() {
        try {
            const r = await fetch(raiz.dataset.tipos, { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error(String(r.status));
            const datos = await r.json();
            const tipos = Array.isArray(datos) ? datos : (datos.tipos ?? []);
            if (!tipos.length) throw new Error('sin tipos');
            movimiento.replaceChildren(...tipos.map(t => {
                const o = new Option(t.etiqueta ?? t.clave, t.clave);
                o.dataset.cuenta = t.cuenta ?? '';
                if (t.naturaleza) o.dataset.naturaleza = t.naturaleza;
                return o;
            }));
            // Solo se ofrecen los sentidos que el backend acepta.
            if (Array.isArray(datos.sentidos)) {
                document.querySelectorAll('input[name="tipo"]').forEach(radio => {
                    radio.disabled = !datos.sentidos.includes(radio.value);
                    radio.closest('label').hidden = radio.disabled;
                });
                if (document.querySelector('input[name="tipo"]:checked')?.disabled) {
                    document.querySelector('input[name="tipo"]:not(:disabled)')?.click();
                }
            }
            aplicarTipo();
        } catch {
            movimiento.replaceChildren(new Option('No se pudieron cargar los tipos', ''));
            avisar('No se pudieron cargar los tipos de movimiento. Recarga la página.');
        }
    }

    aplicarTipo();
    if (raiz.dataset.tipos) cargarTipos();
    documento.focus();
})();
