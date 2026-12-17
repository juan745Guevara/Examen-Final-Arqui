# Prompts usados – Frontend (Lourdes)

Herramienta: Claude Code (VS Code). Formato: Rol / Contexto / Tarea / Restricciones / Resultado. Una etapa por prompt.

## Prompt 1 – Buscador modal de productos (08:25)
Rol: Desarrollador frontend experto en Laravel 12 Blade, HTML, CSS y JS (sin React/Vue).
Contexto: Sistema SisInventarios (este proyecto, en la raíz; ignora la carpeta backend/). Layout en resources/views/layouts/app.blade.php, estilos en public/css/app.css, vista modelo resources/views/ajuste-stock/index.blade.php. Lee docs/PLAN_EXAMEN.md y las imágenes de docs/legacy/ (formSalidas.jpg, formTraslados.jpg, Buscador.jpg).
Tarea: Crear el componente Blade del buscador modal de productos (resources/views/partials/buscador.blade.php): combo de almacén/sucursal, campo que acepta varios términos separados por ";", resultados con Descripción, PU, Stock y Unidad, botones Limpiar/Aceptar/Cancelar. Consume la ruta productos.buscar (GET almacen, q) que devuelve JSON.
Restricciones: Solo vistas, CSS y JS; no tocar app/ ni routes/ (lo hace backend). Responsivo para celular y tablet. Reutilizar las clases existentes de app.css. Deja las otras pantallas pendientes.
Resultado: Buscador reutilizable que luego usarán Entradas/Salidas y Traslados.
Resultado obtenido: creó partials/buscador.blade.php, public/js/buscador.js y estilos en app.css. Pendiente: backend debe dar la ruta productos.buscar y la lista de almacenes.

## Prompt 2 – Entradas/Salidas (08:37)
No hagas commits, yo los haré. Siguiente etapa:
Rol: Desarrollador frontend experto en Laravel 12 Blade, HTML, CSS y JS (sin React/Vue).
Contexto: Con el sistema en estudio (raíz, ignora backend/). Ya existe resources/views/partials/buscador.blade.php y public/js/buscador.js. Revisa docs/legacy/formSalidas.jpg (formulario del sistema legacy).
Tarea: Crear la vista resources/views/movimientos/create.blade.php para registrar Entradas y Salidas: Nº Doc, Fecha, Turno, Detalle Mov. (combo de tipos de movimiento, p. ej. Merma) y texto de detalle; Producto (abre el buscador), Cantidad, botones Agregar/Eliminar; lista de ítems (Código, Movimiento, Cantidad, Producto, PU, Sub_Total) y Total en Documento; botones Registrar, Borrar todo y Cancelar. Al registrar envía por POST a la ruta movimientos.store los datos de cabecera y el arreglo de ítems.
Restricciones: Solo vistas, CSS y JS; no tocar app/ ni routes/. Pensado para celular/tablet: en pantallas pequeñas la lista se muestra como tarjetas y los botones son grandes. Reutilizar las clases de app.css. No hagas commits. Deja las otras pantallas pendientes.
Resultado: Pantalla de Entradas/Salidas lista para conectarse al backend.
Resultado obtenido: creó movimientos/create.blade.php, public/js/movimientos.js y estilos en app.css. Pendiente backend: ruta movimientos.store (POST JSON) y pasar $tiposMovimiento/$almacenes.

## Prompt 3 – Traslados (08:43)
Siguiente etapa. No hagas commits.
Rol: Desarrollador frontend experto en Laravel 12 Blade, HTML, CSS y JS (sin React/Vue).
Contexto: Con el sistema en estudio (raíz, ignora backend/). Ya existen partials/buscador.blade.php (con public/js/buscador.js) y movimientos/create.blade.php. Revisa docs/legacy/formTraslados.jpg y docs/legacy/traslados.xlsx.
Tarea: Crear resources/views/traslados/create.blade.php: bloque ORIGEN (almacén, cuenta, producto con botón Buscar Producto que abre el buscador, cantidad y unidad) y bloque DESTINO igual, Fecha, botones Trasladar y Cerrar. Validar en el navegador que origen y destino no sean el mismo producto, que la cantidad sea mayor a 0 y no supere el stock de origen. Enviar por POST JSON a la ruta traslados.store y mostrar el mensaje de éxito o los errores 422.
Restricciones: Solo vistas, CSS y JS; no tocar app/ ni routes/. Responsivo (en celular los bloques uno debajo del otro). Reutilizar app.css y el mismo estilo de movimientos. No hagas commits. Deja las otras tareas pendientes.
Resultado: Pantalla de traslados lista para conectarse al backend.

## Prompt 4 – Conexión con rutas del backend y menú responsivo (08:55)
Siguiente etapa. No hagas commits.
Rol: Desarrollador frontend experto en Laravel 12 Blade y JS.
Contexto: Se integró el backend de Juan (revisa routes/web.php). No existe productos.buscar pero sí almacen.buscar (GET /almacen/productos); existe GET movimientos.tipos (JSON) y POST movimientos.store. El layout ya muestra el menú por rol con auth()->user()->tieneRol('admin').
Tarea: 1) En public/js/buscador.js y partials/buscador.blade.php usar productos.buscar si existe y si no almacen.buscar; revisa en app/Http/Controllers/AlmacenController.php qué parámetros y JSON usa buscar y adáptate a ellos. 2) En movimientos/create.blade.php y public/js/movimientos.js, si no se pasa $tiposMovimiento, cargar los tipos desde movimientos.tipos (revisa MovimientoController para el formato). 3) En layouts/app.blade.php agregar los enlaces "Entradas/Salidas" (movimientos.create) y "Traslados" (traslados.create) solo si la ruta existe (Route::has), visibles para ADMIN y ALMACEN; y que en celular el menú se vea como botón desplegable.
Restricciones: Solo resources/ y public/; no tocar app/ ni routes/. Mantener la lógica de roles existente. No hagas commits.
Resultado: Vistas conectadas a las rutas reales del backend y menú completo y responsivo.