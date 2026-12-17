# Análisis de la clase (05-12-2026) – Preparación Examen Final Arquitectura de Software

Fuente: transcripción completa de Teams (3h27m) + revisión de fotogramas del video (cada 10 s).
Capturas clave en `_analisis_video/` (hoja_XXX.jpg = mosaicos con hora; full_*.jpg = pantallas completas).

## 1. El caso modelo: "SisInventarios" (ajuste de stock)
- Laravel 12 (PHP 8.3), Blade + Livewire (el docente NO quiere React/Vue/Svelte: "por cuestión del docente se usa Blade -> Livewire").
- Laragon (Apache), dominio local `sisinventarios.test`.
- BD legada Firebird 3.0 `STORE.FDB` (charset WIN1252), administrada con FlameRobin. En su PC: `D:\HSWARE\ecorsasoft\STORE.FDB`; en el prompt: `D:\hsware\sysinventarios\store.fdb`.
- Paquete Laravel: `xgrz/firebird-support`. PHP necesita `pdo_firebird` + `fbclient.dll` (de `Firebird\bin`) copiado a la carpeta de PHP/Apache.
- Eloquent apuntando a CUENTAS y REGISTRO (la PK de CUENTAS es `LINK`).

## 2. Tablas
### CUENTAS (catálogo de cuentas + productos)
- `LINK` (PK, código contable; productos bajo `20801…`, ej. 2080100000247), `PRODUCTO` (código de barras/EAN = CUBSO, puede repetirse por lotes), `DETALLE`, `CANTIDAD` (stock, lo mantienen los triggers), `ESPRODUCTO`=1.
- Búsqueda: `WHERE C.LINK LIKE '20801%' AND (PRODUCTO = :cod OR DETALLE LIKE :txt)`.
### REGISTRO (movimientos / asientos) – campos vistos en FlameRobin
NOREG (int, not null), FECHA, DETALLE varchar(128), UNIDAD, PRODUCTO varchar(18), CALCULO, CANCELADO, RESTO, TURNO, TIPO_SESION smallint, NICK varchar(32), CODIGO_VENDEDOR, RESPONSABLE, LINK varchar(32), ULINK varchar(32), DUAL int, FECHADETALLE, CANTIDAD numeric(16,6), PC, PV, MONTO numeric(16,6), UNIDADPRODUCTO, PU, LIBROCONTABLE varchar(4), CUENTACONTABLE varchar(12), ESPRODUCTO, MARCA, TAMANIO, PCUSD, DESPLIEGUE, TIPOISC, TASAISC, TIPODSCTO, DSCTOUNIT, … (más campos abajo).
- `NOREG` sale del generador `GEN_NOREG`/`GENNOREG` (creciente, no consecutivo).
- `DUAL` = el PRIMER noreg generado en esa transacción (agrupa el asiento).
- `TIPO_SESION`: 0 sistema, 1 caja, 2x venta (punto de venta x), 3 almacén, 4 inventario, 5 utilidades, 6 liquidación, 7 número.
- `TIPO_OPERACION` SUNAT (1001…) → 0 para inventario.
- Usar como ejemplo filas existentes con TIPO_SESION = 3 para llenar el resto de campos.

## 3. Lógica del ajuste (partida doble)
1. Buscar producto por código (PRODUCTO) o descripción (DETALLE).
2. Mostrar stock del sistema; casilla para ingresar el stock REAL.
3. diferencia = real − sistema. Insertar en UNA transacción:
   - Registro 1: LINK = cuenta del producto 20801…, CANTIDAD = diferencia, MONTO = diferencia × PU.
   - Registro 2: contrapartida en cuenta **3707** (sobrantes/faltantes), MONTO = −monto.
   - Ambos con el mismo DUAL (= primer NOREG). **SUMA(MONTO) = 0** o se descuadra el balance.
   - Si algo falla → rollback de todo ("TRANSACCIÓN EN DB: insert + 20801 / insert − 3707").
4. Los triggers actualizan CUENTAS.CANTIDAD.
5. Guardar bitácora en tabla INVENTARIO: fecha, hora, usuario, tarea, producto, cantidad.
- Pista de examen: calcular stock hasta un NOREG concreto (concurrencia): `SELECT SUM(CANTIDAD) FROM REGISTRO WHERE ULINK = :link AND NOREG <= :n`.
- Formas de mantener stock: campos computed-by, capa modelo (software), triggers (usado aquí), pool/ciclos.
- Metadata (DDL: tablas, SP, triggers, generadores, vistas, UDF) vs datos (DML).

## 4. Prompts que usó el docente (formato Rol/Contexto/Tarea/Restricciones/Resultado)
**Etapa 1 – Backend**
- Rol: Programador experto en Laravel y base de datos Firebird.
- Contexto: Sistema de inventario con arquitectura distribuida en Backend en Laravel y frontEnd en html + css + js compatible con Android, iOS, Windows y Linux.
- Tarea: Crear una carpeta para el BackEnd y otra para el FrontEnd; en esta primera etapa, en el BackEnd crear un aplicativo Laravel 12 (php 8.3) y agregar el paquete xgrz/firebird-support para conexión Firebird 3.0 con la BD en D:\hsware\sysinventarios\store.fdb.
  1) ubicar un producto por código de barras (PRODUCTO) o descripción (DETALLE); 2) casilla para ingresar el stock REAL; 3) almacenar en tabla inventario fecha, hora, usuario, tarea, producto, cantidad; 4) asentar el registro para el cálculo del inventario.
- Restricciones: por ahora solo backend, incluye pruebas unitarias; store.fdb ya tiene metadata y data, no son necesarias migraciones ni seeders.
- Resultado: carpeta de proyecto Laravel 12.

**Etapa 2 – Login**
- Rol: Programador experto en Laravel y Firebird. Contexto: con el sistema en estudio.
- Tarea: Habilitar las migraciones para el sistema de autenticación de Laravel para controlar el ingreso al sistema de inventarios; preparar migraciones y con un seeder insertar usuario ADMIN, clave Abcd1234$.
- Restricciones: usar el propio sistema de login de Laravel, deja las otras tareas pendientes, solo ocúpate del login.
- Resultado: Front end para login que me permita ingresar al sistema.

**Etapa 3 – Producto final**
- Tarea: Crear el SPA front end según pantalla (prototipo en Paint), búsqueda de productos por código (PRODUCTO) o descripción (DETALLE), asentar un registro para el stock cuentas 20801… y su contrapartida a la cuenta 3707; para noreg usa GENNOREG; el dual debe ser el primer noreg generado en esa transacción; las operaciones de almacén son TIPO_SESION = 3, guíate de esos registros.
- Restricciones: en el registro deben estar ambos registros y la suma (MONTOS) debe dar cero para no descuadrar el balance.
- Resultado: Front end para ajuste de stock.

## 5. Resultado final mostrado
- Rutas (web.php): guest → GET/POST /login; auth → POST /logout, /, /estado, /cuentas, /cuentas/{cuenta}, /registros, /registros/{registro}, /almacen/nuevo, /almacen/productos, POST /almacen, GET /ajuste-stock, /ajuste-stock/productos, POST /ajuste-stock.
- Estructura: app/Http/Controllers (AjusteStock, Almacen, Auth/Login, Cuenta, Estado, Registro), app/Services/Almacen, app/Services/EstadoBaseDatos.php, tests/.
- Pruebas: `php artisan test --filter AjusteStock` sobre una COPIA `STORE_PRUEBAS.FDB`, con transacciones revertidas (no ensucia la BD real); casos: cantidad mayor/menor/positiva.
- Menú: Cuentas, Registro, Almacén, Ajuste de stock, Estado, ADMIN/Salir. Login "SisInventarios".
- Prototipo de pantalla hecho en Paint: LISTA DE PRODUCTOS (producto/detalle/cantidad), BUSCAR, AJUSTAR CANTIDAD DE STOCK, REGISTRAR.

## 6. Forma de trabajo que evalúa
- Claude Code en VS Code (Opus, "Medium"), una etapa por prompt, "deja las otras tareas pendientes".
- `git init` / commit después de cada paso del agente; revisar .gitignore (vendor, .env).
- Carpeta de prototipos, specs/MD, README. Commits de cada integrante (grupo de 4, 3 horas).
- Al copiar proyecto: `composer install`, `.env`, `php artisan key:generate`.
- Extraer DDL de la BD (FlameRobin → Database Properties → DDL) y dárselo a la IA como contexto/skill.

---
## 7. VERIFICADO en el código del docente (sisinventarios) y en storebk.fbk — CORRIGE lo anterior
- Generador real: **GENNROREG** (no GEN_NOREC/GENNOREG). Existe también el SP `MAXNROREG` que hace `GEN_ID(GENNROREG,1)`.
- CUENTAS: PK Eloquent = **NOREG**; `LINK` código único; `ULINK` = LINK del padre. Productos de stock: `ULINK = '20801'` y `ESPRODUCTO = 1`.
- REGISTRO.`ULINK` apunta a CUENTAS.LINK (la cuenta afectada). `FECHADETALLE` y `UNIDADPRODUCTO` son COMPUTED BY (no se insertan). Campo `TIPOOPERACION` = 0.
- Ajuste (/ajuste-stock): 2 líneas, TIPO_SESION=3, TURNO=-1, NICK/CODIGO_VENDEDOR = usuario, PC=PV=costo del producto, MONTO = cantidad × PC.
  - Línea 1 (NOREG = primero) → contrapartida ULINK **3707**, signo opuesto. Línea 2 → producto. **DUAL = NOREG de la línea 1**.
  - Detalles: "Sobrantes  5 NIU <cod>;" / "Stock Sobrantes  -5.00 NIU <cod>;" ; "Salidas  5 NIU <cod>;" / "Stock Salidas  5 NIU <cod>;".
  - `SELECT ... FROM CUENTAS WHERE NOREG=? WITH LOCK` (bloqueo por concurrencia) y verificación suma MONTO = 0.
- Movimientos de almacén (/almacen/nuevo) usan contrapartida **5932** (Utilidades Empresa).
- TIPO_SESION (según código): 0 Sistema, 1 Caja, 2 Venta (2x = PV x), 3 Almacén, 4 Servicios inicial, 5 Liquidación, 7 Carga inicial.
- Triggers (AFTER) en REGISTRO: RECALCULO_R_INSERTAR / _ACTUALIZAR / _BORRADO → `UPDATE CUENTAS SET MONTO=SUM(MONTO), CANTIDAD=SUM(CANTIDAD) WHERE LINK = NEW.ULINK`. En CUENTAS: RECALCULO_C_* propagan MONTO al padre.
  - Observación: en RECALCULO_R_ACTUALIZAR, el bloque de CANTIDAD usa `SUMAA - OLD.MONTO + NEW.MONTO` (debería ser CANTIDAD) → posible bug/pregunta.
- pdo_firebird: `beginTransaction()` en autocommit NO revierte; el docente lo resolvió con `App\Database\FirebirdConnection` (apaga ATTR_AUTOCOMMIT). Clave para pruebas.
- Pruebas: 3 suites (Unit 10 archivos, Feature 5, Integration 6; ~110 casos) sobre `storage/firebird/STORE_PRUEBAS.FDB` (gitignored).
- storebk.fbk: backup gbak de `D:\HSWARE\ecorsasoft\STORE.FDB`, 23-11-2026, charset WIN1252 (formato de backup FB 2.5; se restaura con gbak de 2.5 o 3.0).

## 8. Lo que el sistema del docente NO tiene aún (candidatos de examen)
1. Tabla **INVENTARIO** (bitácora: fecha, hora, usuario, tarea, producto, cantidad) — estaba en el prompt de la etapa 1 pero no está implementada.
2. Stock calculado **hasta un NOREG** (`SUM(CANTIDAD) WHERE ULINK=:link AND NOREG<=:n`).
3. Kardex / historial de ajustes por producto, reportes, diccionario de datos, prototipos y specs en el repo.

---
## 9. VERIFICADO con store_ddl.sql (tu STOREF.FDB, Firebird 3.0 ODS 12)
- 108 tablas, 28 SP, 6 vistas, 8 triggers, generadores GENNROREG y GENNROATENCION. Sin FOREIGN KEYs (relaciones lógicas).
- TIPO_SESION oficial (COMMENT en la BD): 0 Sistema, 1 Caja, 2 Venta, 3 Almacén, 4 Recepción, 5 Liquidación, 6 Bancos, 7 Exportación, 8 Cierre, 9 Descuentos, 10 Otros.
- Triggers: RECALCULO_R_INSERTAR = AFTER INSERT; RECALCULO_R_ACTUALIZAR = BEFORE UPDATE (bug en bloque CANTIDAD); RECALCULO_R_BORRADO = BEFORE DELETE.
- Ya existen SP de kardex: ARRASTRE_STOCK(fechai, fechaf, producto) y MOVIMIENTOSPRODUCTO(fechai, fechaf, ulink); vista VREGISTRO234R1 (pensada para libros RS 234-2006).
- Tabla CONTEO = conteo de CAJA (no de inventario). La tabla INVENTARIO no existe → hay que crearla.
- Aún NO existe la tabla users en tu base (se crea con `php artisan migrate --seed`).

## 10. Documentos SUNAT recibidos y para qué sirven
- AjustesValidacionesCPEv20261125.xlsx: reglas de validación (hojas Factura2_0, Boleta2_0, NotaCredito2_0, NotaDebito2_0, CódigosRetorno, y hoja **Catálogos = Anexo 8 actualizado**).
- anexoE-245-2017.pdf: Anexo 8 – Catálogos 01..59 (versión 2017).
- Guías XML 2.1: factura (102 p.), boleta (66), nota de crédito (50), nota de débito (49).
- manual_programador_sunat.pdf (2021): nombre XML/ZIP, sendBill/sendSummary/getStatus, CDR, firma, contingencia.
- Archivos XSD 2.1 (zip): para validar XML en pruebas unitarias.
- Carpeta sunat/: formatos RS 234-2006 (libros). **Formato 12.1 (inventario permanente en unidades físicas = KARDEX) y 13.1 (valorizado)** encajan con el caso de inventarios. Tablas: 5 tipo existencia (01 mercadería), 6 unidad (07 unidades), 10 tipo comprobante, 12 tipo operación (01 venta, 02 compra, 13 mermas, 16 saldo inicial, 99 otros → ajuste).
- ⚠ CUL-….pdf es tu Certificado Único Laboral (DNI, domicilio): NO subirlo al repo.
