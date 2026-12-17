/*
 * Traslados entre almacenes (traslados/create.blade.php).
 * Usa el buscador modal (public/js/buscador.js) y envía el traslado por POST JSON a traslados.store.
 */
(() => {
    const raiz = document.getElementById('traslados');
    if (!raiz) return;

    const $ = id => document.getElementById(id);
    const mensaje = $('tras-mensaje');
    const fecha = $('tras-fecha');
    const btnTrasladar = $('tras-trasladar');
    const previa = $('tras-previa');
    const lineas = $('tras-lineas');
    const token = document.querySelector('meta[name="csrf-token"]').content;

    const numero = n => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });
    const dinero = n => Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 5 });
    const redondear = n => Math.round(n * 1e5) / 1e5;
    const nombreAlmacen = link => {
        const o = [...($('buscador-almacen')?.options ?? [])].find(op => op.value === String(link));
        return o ? o.textContent.trim() : String(link);
    };

    // Estado de cada bloque.
    const lados = {};
    for (const lado of ['origen', 'destino']) {
        const bloque = $(`tras-${lado}`);
        const campo = nombre => bloque.querySelector(`[data-campo="${nombre}"]`);
        lados[lado] = {
            lado, bloque,
            almacen: raiz.dataset.almacen,
            producto: null, // { id (NOREG), codigo (LINK o código), producto, detalle, unidad, stock, pc }
            el: { almacen: campo('almacen'), producto: campo('producto'), cuenta: campo('cuenta'),
                  cantidad: campo('cantidad'), unidad: campo('unidad'), info: campo('info') },
        };
    }
    const O = lados.origen, D = lados.destino;
    let destinoEditado = false; // mientras no se edite, la cantidad destino copia la de origen
    let enviando = false;

    function avisar(texto, tipo = 'errores', enlace = null) {
        mensaje.className = `panel ${tipo}`;
        mensaje.textContent = texto;
        if (enlace) {
            const a = document.createElement('a');
            a.href = enlace; a.textContent = ' Ver registro';
            mensaje.append(a);
        }
        mensaje.hidden = !texto;
        if (texto) mensaje.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function pintarLado(l) {
        l.el.almacen.textContent = nombreAlmacen(l.almacen);
        const p = l.producto;
        l.el.cuenta.value = p ? p.codigo : '';
        l.el.unidad.textContent = p?.unidad || 'NIU';
        l.el.info.textContent = p
            ? `Stock ${numero(p.stock)} ${p.unidad} · PC ${dinero(p.pc)}`
            : 'Ningún producto seleccionado.';
        l.bloque.classList.toggle('con-producto', !!p);
    }

    /* ---------- Validación (en vivo y al enviar) ---------- */

    function errores() {
        const lista = [];
        const cO = Number(O.el.cantidad.value), cD = Number(D.el.cantidad.value);
        if (!O.producto) lista.push([O.el.producto, 'Elige el producto de origen.']);
        if (!D.producto) lista.push([D.el.producto, 'Elige el producto de destino.']);
        if (O.producto && D.producto && O.producto.id === D.producto.id)
            lista.push([D.el.producto, 'El producto de origen y de destino no pueden ser el mismo.']);
        if (!(cO > 0)) lista.push([O.el.cantidad, 'La cantidad de origen debe ser mayor que 0.']);
        else if (O.producto && cO > O.producto.stock)
            lista.push([O.el.cantidad, `La cantidad de origen supera el stock disponible (${numero(O.producto.stock)} ${O.producto.unidad}).`]);
        if (!(cD > 0)) lista.push([D.el.cantidad, 'La cantidad de destino debe ser mayor que 0.']);
        if (!fecha.value) lista.push([fecha, 'Ingresa la fecha.']);
        else if (fecha.max && fecha.value > fecha.max) lista.push([fecha, 'La fecha no puede ser posterior a hoy.']);
        return lista;
    }

    function marcar(lista) {
        for (const el of [O.el.producto, D.el.producto, O.el.cantidad, D.el.cantidad, fecha])
            el.toggleAttribute('aria-invalid', lista.some(([e]) => e === el));
    }

    function actualizar() {
        const lista = errores();
        // Solo se marcan en rojo los campos que el usuario ya tocó (evita ver todo en rojo al abrir).
        marcar(lista.filter(([el]) => el.dataset.tocado));
        btnTrasladar.disabled = enviando;
        pintarPrevia(lista.length === 0);
    }

    /* ---------- Vista previa de los 3 registros (traslados.xlsx) ---------- */

    function pintarPrevia(valido) {
        previa.hidden = !valido;
        if (!valido) return;
        const cO = Number(O.el.cantidad.value), cD = Number(D.el.cantidad.value);
        const mO = redondear(-cO * O.producto.pc), mD = redondear(cD * D.producto.pc);
        const filas = [
            [`TRASLADO A ${D.producto.detalle}`, O.producto.codigo, -cO, O.producto.pc, mO],
            [`TRASLADO DE ${O.producto.detalle}`, D.producto.codigo, cD, D.producto.pc, mD],
            [`Dif. por traslado de productos ${O.producto.codigo} a ${D.producto.codigo}`, D.producto.codigo, null, O.producto.pc, redondear(-(mO + mD)) || 0],
        ];
        lineas.replaceChildren(...filas.map(([det, cuenta, cant, pc, monto]) => {
            const tr = document.createElement('tr');
            [[det, 'principal'], [cuenta, '', 'Cuenta'], [cant === null ? '—' : numero(cant), 'num' + (cant < 0 ? ' negativo' : ''), 'Cantidad'],
             [dinero(pc), 'num', 'PC'], [dinero(monto), 'num' + (monto < 0 ? ' negativo' : ''), 'Monto']]
                .forEach(([texto, clase, titulo]) => {
                    const td = tr.insertCell();
                    td.textContent = texto;
                    if (clase) td.className = clase;
                    if (titulo) td.dataset.titulo = titulo;
                });
            return tr;
        }));
    }

    /* ---------- Buscador ---------- */

    async function buscar(l) {
        if (!window.Buscador) { avisar('No se pudo cargar el buscador de productos.'); return; }
        const texto = l.producto ? '' : l.el.producto.value;
        const p = await Buscador.abrir({ almacen: l.almacen, q: texto });
        l.el.producto.dataset.tocado = '1';
        if (!p) { l.el.producto.focus(); actualizar(); return; }
        l.almacen = p.almacen;
        l.producto = { id: p.id, codigo: p.codigo, producto: p.producto, detalle: p.detalle, unidad: p.unidad || 'NIU', stock: p.stock, pc: p.pc || p.pu };
        l.el.producto.value = [p.producto, p.detalle].filter(Boolean).join(' ');
        pintarLado(l);
        if (O.producto && D.producto && O.producto.id === D.producto.id) {
            avisar('El producto de origen y de destino no pueden ser el mismo.');
        } else {
            avisar('');
        }
        if (O.producto && D.producto && O.producto.unidad !== D.producto.unidad) {
            avisar(`Atención: las unidades son distintas (${O.producto.unidad} → ${D.producto.unidad}). Revisa la cantidad de destino.`, 'aviso');
        }
        // Siguiente paso natural: cantidad del mismo bloque, o el producto destino si la cantidad ya está.
        const siguiente = l === O && O.el.cantidad.value && !D.producto ? D.el.producto : l.el.cantidad;
        siguiente.focus();
        siguiente.select?.();
        actualizar();
    }

    for (const l of [O, D]) {
        l.bloque.querySelector('[data-accion="buscar"]').addEventListener('click', () => buscar(l));
        l.el.producto.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); buscar(l); } });
        l.el.producto.addEventListener('input', () => {
            if (l.producto) { l.producto = null; pintarLado(l); }
            actualizar();
        });
        l.el.cantidad.addEventListener('input', () => {
            l.el.cantidad.dataset.tocado = '1';
            if (l === D) destinoEditado = D.el.cantidad.value !== '';
            if (l === O && !destinoEditado) D.el.cantidad.value = O.el.cantidad.value;
            actualizar();
        });
        l.el.cantidad.addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            if (l === O) (D.producto ? D.el.cantidad : D.el.producto).focus();
            else $('tras-form').requestSubmit();
        });
    }
    fecha.addEventListener('input', () => { fecha.dataset.tocado = '1'; actualizar(); });

    /* ---------- Enviar ---------- */

    function limpiar() {
        for (const l of [O, D]) {
            l.producto = null;
            l.el.producto.value = '';
            l.el.cantidad.value = '';
            delete l.el.producto.dataset.tocado;
            delete l.el.cantidad.dataset.tocado;
            pintarLado(l);
        }
        destinoEditado = false;
        actualizar();
    }

    $('tras-form').addEventListener('submit', async e => {
        e.preventDefault();
        if (enviando) return;
        const lista = errores();
        if (lista.length) {
            lista.forEach(([el]) => { el.dataset.tocado = '1'; });
            marcar(lista);
            avisar(lista.map(([, t]) => t).join(' '));
            lista[0][0].focus();
            return;
        }

        const datos = {
            // Formato de TrasladoController@store: origen/destino = CUENTAS.NOREG.
            origen: Number(O.producto.id),
            destino: Number(D.producto.id),
            cantidad_origen: Number(O.el.cantidad.value),
            cantidad_destino: Number(D.el.cantidad.value),
            fecha: fecha.value,
            almacen_origen: O.almacen,
            almacen_destino: D.almacen,
        };

        enviando = true;
        btnTrasladar.disabled = true;
        btnTrasladar.textContent = 'Trasladando…';
        try {
            const r = await fetch(raiz.dataset.trasladar, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(datos),
            });
            const resp = await r.json().catch(() => ({}));

            if (r.ok && !r.redirected && (r.status === 201 || resp.dual)) {
                const texto = `${(resp.message || 'Traslado registrado.').replace(/\.$/, '')}: ${numero(datos.cantidad_origen)} ${O.producto.unidad} de ${O.producto.detalle} a ${D.producto.detalle}.`;
                const primera = resp.noregs?.[0];
                const enlace = resp.url || (primera && raiz.dataset.registro ? raiz.dataset.registro.replace('999999999', primera) : null);
                limpiar();
                avisar(`${texto}${resp.dual ? ` DUAL ${resp.dual}.` : ''}`, 'exito', enlace);
                O.el.producto.focus();
            } else if (r.ok) {
                avisar('Respuesta inesperada del servidor: puede que la sesión haya expirado. Recarga la página y revisa si el traslado se registró.');
            } else if (r.status === 419 || r.status === 401) {
                avisar('La sesión expiró. Recarga la página e inicia sesión.');
            } else if (r.status === 403) {
                avisar('Tu usuario no tiene permiso para registrar traslados.');
            } else {
                avisar(resp.errors ? Object.values(resp.errors).flat().join(' ') : (resp.message || 'No se pudo registrar el traslado.'));
            }
        } catch {
            avisar('Error de conexión. Verifica la red e inténtalo de nuevo.');
        } finally {
            enviando = false;
            btnTrasladar.textContent = 'Trasladar';
            actualizar();
        }
    });

    $('tras-cerrar').addEventListener('click', e => {
        const pendiente = O.producto || D.producto || O.el.cantidad.value;
        if (pendiente && !confirm('Hay un traslado sin registrar. ¿Cerrar de todos modos?')) e.preventDefault();
    });

    pintarLado(O);
    pintarLado(D);
    actualizar();
    O.el.producto.focus();
})();
