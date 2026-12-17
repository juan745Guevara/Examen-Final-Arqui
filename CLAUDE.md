# Contexto del proyecto (lo lee Claude Code automáticamente)

Examen final de Arquitectura de Software – Grupo A – cliente **Market Campo Verde**.
Sistema de inventarios **Laravel 12 (PHP 8.3)** sobre base **Firebird 3.0** legacy (`STORE.FDB`, WIN1252), arquitectura **por capas / MVC**:
Vistas Blade (responsivas, celular/tablet) → Controladores → Servicios (`app/Services/...`) → Firebird (SQL directo con la conexión `firebird`).

Documentación obligatoria a revisar antes de programar:
- `docs/AS Examen Final.docx` – enunciado (requisitos a, b, c, d).
- `docs/PLAN_EXAMEN.md` – análisis de los requisitos, formatos exactos de REGISTRO y reparto.
- `docs/DICCIONARIO_DATOS.md` y `docs/store_ddl.sql` – estructura de la base.
- `docs/legacy/` – `cifrado.pas`, `formSalidas.jpg`, `formTraslados.jpg`, `Buscador.jpg`, `salidas.xlsx`, `traslados.xlsx`.

## Reglas de la base (no romper)
- **No crear ni alterar tablas legacy.** No usar migraciones sobre ellas.
- `CUENTAS`: PK `NOREG`; `LINK` código único; `ULINK` = padre. Productos: `ESPRODUCTO = 1`, hijos del almacén (ej. `ULINK = '20801'` Market Campo Verde). `CANTIDAD` (stock) y `MONTO` los recalculan los triggers `RECALCULO_*`: **nunca actualizarlos a mano**.
- `REGISTRO`: solo **INSERT**. `NOREG` = `SELECT GEN_ID(GENNROREG,1) FROM RDB$DATABASE`. `ULINK` = cuenta afectada. Las líneas de una operación comparten `DUAL` y **la suma de MONTO por DUAL debe ser 0**. No insertar `FECHADETALLE` ni `UNIDADPRODUCTO` (COMPUTED BY).
- Toda operación va en **una transacción** (`DB::connection('firebird')->transaction(...)`); la clase `App\Database\FirebirdConnection` ya hace que el rollback funcione. Bloquear el producto con `SELECT ... WITH LOCK`.
- Los registros deben ser **idénticos** a los del legacy (`docs/legacy/salidas.xlsx`, `traslados.xlsx`): mismos campos, signos, TIPO_SESION, DUAL y formato de DETALLE.
- Usuarios: tabla legacy `FBUSERSV4` (`NICK`, `CLAVE` cifrada con `cifrado.pas`, `CATEGORIA` = rol). **No bcrypt.** Roles: ADMIN todo; ALMACEN solo ajuste de stock, traslados, entradas/salidas y almacenes.

## Reglas de trabajo
- Una tarea por prompt; **deja las otras tareas pendientes**. Solo tocar los archivos de tu rol.
- Reutilizar el estilo de `app/Services/Almacen/AjustarStock.php` y `LineasMovimiento.php`.
- Vistas: Blade + JS simple (sin React/Vue), mobile first, mismo layout `layouts/app.blade.php`.
- Pruebas: PHPUnit sobre la copia `storage/firebird/STORE_PRUEBAS.FDB` (ver `tests/TestCase.php`), nunca la base real.
- Nunca subir `.env`, `vendor/`, `*.FDB`, `*.FBK`.
- Al terminar cada paso: indicar qué archivos cambiaron y cómo probarlo, para hacer commit.
