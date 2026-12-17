# Prompts usados – Frontend (Lourdes)

Herramienta: Claude Code (VS Code). Formato: Rol / Contexto / Tarea / Restricciones / Resultado. Una etapa por prompt.

## Prompt 1 – Buscador modal de productos (08:25)
Rol: Desarrollador frontend experto en Laravel 12 Blade, HTML, CSS y JS (sin React/Vue).
Contexto: Sistema SisInventarios (este proyecto, en la raíz; ignora la carpeta backend/). Layout en resources/views/layouts/app.blade.php, estilos en public/css/app.css, vista modelo resources/views/ajuste-stock/index.blade.php. Lee docs/PLAN_EXAMEN.md y las imágenes de docs/legacy/ (formSalidas.jpg, formTraslados.jpg, Buscador.jpg).
Tarea: Crear el componente Blade del buscador modal de productos (resources/views/partials/buscador.blade.php): combo de almacén/sucursal, campo que acepta varios términos separados por ";", resultados con Descripción, PU, Stock y Unidad, botones Limpiar/Aceptar/Cancelar. Consume la ruta productos.buscar (GET almacen, q) que devuelve JSON.
Restricciones: Solo vistas, CSS y JS; no tocar app/ ni routes/ (lo hace backend). Responsivo para celular y tablet. Reutilizar las clases existentes de app.css. Deja las otras pantallas pendientes.
Resultado: Buscador reutilizable que luego usarán Entradas/Salidas y Traslados.
Resultado obtenido: creó partials/buscador.blade.php, public/js/buscador.js y estilos en app.css. Pendiente: backend debe dar la ruta productos.buscar y la lista de almacenes.