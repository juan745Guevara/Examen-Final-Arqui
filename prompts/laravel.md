# Prompts usados – Backend Laravel (Juan)

Herramienta: Claude Code (VS Code). Formato: Rol / Contexto / Tarea / Restricciones / Resultado. Una etapa por prompt, cada una en su rama y con su PR a `main`.
Reglas dadas al agente durante toda la sesión: trabajar siempre en una rama creada desde `main`; solo tocar `app/`, `routes/` y `config/` (las vistas son de Front, las pruebas de Pruebas, `database/` y `docs/` de BD); no escribir pruebas nuevas; commits en español con Conventional Commits; nunca subir `.env`, `vendor/`, `*.FDB` ni `*.FBK`.

## Prompt 0 – Levantar el sistema y leer la documentación
Pedido: "Trata de levantar el sistema" y "lee la documentación" (`CLAUDE.md`, `docs/PLAN_EXAMEN.md`, `docs/DICCIONARIO_DATOS.md`, `docs/legacy/`).
Resultado obtenido: se generó `APP_KEY` y se corrigió la ruta de la base en `.env`. Las bases legacy son ODS 11.2 (Firebird 2.5) y no abren en Firebird 3.0, así que se restauró `storage/firebird/STORE_PRUEBAS.FBK` con `gbak` de Firebird 3 en una copia local (`STORE_FB3.FDB`), sin tocar los originales. Servidor con `php artisan serve`.

## Prompt 1 – Login legacy y roles (requisito a)
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Tabla FBUSERSV4(NICK PK, CLAVE varchar(18) cifrada, CATEGORIA = rol, NOMBRE, APELLIDOPAT). Adjunto cifrado.pas (sustitución carácter por carácter).
Tarea: 1) Portar encriptasimple2/desencriptasimple2 a PHP (App\Support\CifradoLegacy). 2) Crear un UserProvider 'legacy' que busque por NICK y valide encriptasimple2(password) === trim(CLAVE); modelo UsuarioLegacy sobre FBUSERSV4 (PK NICK, sin timestamps, solo lectura). 3) Configurar config/auth.php para usarlo y dejar de usar la tabla users. 4) Middleware 'rol': ADMIN accede a todo, ALMACEN solo a ajuste de stock, traslados, entradas/salidas y almacenes.
Restricciones: No usar bcrypt ni modificar FBUSERSV4. Deja las demás tareas pendientes.
Resultado: Login con usuario y clave del sistema anterior y menú/rutas según rol.
Resultado obtenido (PR #1): `CifradoLegacy`, `Rol`, `UsuarioLegacy`, `LegacyUserProvider`, middleware `VerificarRol` (alias `rol`, ejecutado antes del route-model binding), menú por rol y redirección a la página de inicio de cada rol. Se eliminó la tabla `users`. Hallazgo: el cifrado legacy no es una biyección perfecta (`;` y `/` se cifran igual), por eso el login compara `encriptar(clave) === CLAVE` y nunca descifra. En FBUSERSV4 solo hay 1 ADMIN y 6 VENDEDOR; las categorías de cada rol se configuran con `ROLES_ADMIN` / `ROLES_ALMACEN`.

## Prompt 2 – Entradas y salidas (requisitos b y d)
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Adjunto salidas.xlsx: registros que genera el sistema legacy para una Merma (2 líneas por producto).
Tarea: Servicio RegistrarSalidaEntrada que, en UNA transacción, por cada ítem inserte en REGISTRO exactamente con este formato: DUAL = GEN_ID(GENNROREG,1) pedido aparte antes de las líneas; línea 1 contrapartida en la cuenta del tipo de movimiento (Merma = 593109) con CANTIDAD +n y MONTO +n*PC; línea 2 en el producto con 'Stock ' + mismo detalle, CANTIDAD −n, MONTO −n*PC. DETALLE = "<Tipo> <glosa> Doc Nº<doc>; <n> <UNIDAD> <PRODUCTO>;" cortado a 64 caracteres. TIPO_SESION=3, TURNO=0, NICK y CODIGO_VENDEDOR = usuario, PC=PV=costo, CALCULO=0, CANCELADO=0. Entrada = signos invertidos. Varias líneas por documento.
Restricciones: suma de MONTO por DUAL = 0; rollback si falla; no tocar CUENTAS.CANTIDAD (lo hacen los triggers).
Resultado: Endpoint POST /movimientos y controlador listo para la vista.
Resultado obtenido (PR #2): `LineasSalidaEntrada` (clase pura que arma las 2 líneas), `RegistrarSalidaEntrada` (transacción, `SELECT … WITH LOCK` del producto, control de stock, verificación de suma 0), `MovimientoController` con `GET /movimientos/tipos` y `POST /movimientos` (201 / 422 / 409) y los tipos de movimiento en `config/inventario.php`. Verificado contra salidas.xlsx (líneas idénticas, mismos NOREG y DUAL) y sobre la copia de la base dentro de una transacción revertida.

## Prompt 3 – Traslados entre almacenes (requisitos c y d)
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Adjunto traslados.xlsx con las 3 líneas que genera el legacy.
Tarea: Servicio RegistrarTraslado(origen, destino, cantOrigen, cantDestino, fecha) que inserte en una transacción: línea 1 origen "TRASLADO A <detalle destino>" CANTIDAD −cantOrigen MONTO −cantOrigen*PC; línea 2 destino "TRASLADO DE <detalle origen>" CANTIDAD +cantDestino MONTO +cantDestino*PC; línea 3 "Dif. por traslado de productos <linkOrigen> a <linkDestino>" en la cuenta destino, CANTIDAD NULL, MONTO = −(monto1+monto2). DUAL = NOREG de la línea 1. TIPO_SESION=30, TURNO=0, IGV=0.18, PU=PU_OR=PV, SUBTOTAL=MONTO, ESPRODUCTO=1, ITEM=0, RESTO=0, CANCELADO=0.
Restricciones: validar stock suficiente en origen; origen ≠ destino; suma MONTO = 0.
Resultado: Endpoint POST /traslados.
Resultado obtenido (PR #3): `LineasTraslado`, `RegistrarTraslado` (bloquea ambos productos en orden fijo para evitar deadlocks) y `POST /traslados`. Donde el prompt y el Excel no coincidían se siguió el Excel: PU = PU_OR = `CUENTAS.PU` (4.5, precio de venta) y no PV (3.4).

## Prompt 4 – Buscador de productos (requisitos b y c)
Tarea: Endpoint GET /productos/buscar?almacen=20801&q=ajinomen;Gallina que divida q por ';' y exija que cada término esté en DETALLE (CONTAINING) o sea igual a PRODUCTO, filtrando CUENTAS.ULINK = almacen y ESPRODUCTO = 1; devuelve LINK, DETALLE, PV, CANTIDAD, UNIDAD, PC. Endpoint GET /almacenes con las cuentas hijas de 208.
Resultado obtenido (PR #5): `BuscarProductos` y `ProductoController`. Además de lo pedido devuelve NOREG y PRODUCTO, que las vistas necesitan para registrar.

## Prompt 5 – Integración con las vistas del frontend
Pedido: revisar si las pantallas de Front (PR #6) funcionan con la API y corregir del lado del backend sin tocar sus archivos.
Resultado obtenido (PR #8): las vistas enviaban otros nombres de campos y los POST respondían 422. Se agregaron `GET /movimientos/nuevo` y `GET /traslados/nuevo`, `POST /movimientos` acepta también el formato de la vista y los productos se aceptan por LINK (texto) o NOREG (número). Nuevo `ProductoAlmacen`, que exige que el producto cuelgue de un almacén: en el legacy hay cuentas contables con ESPRODUCTO = 1 (593109 Mermas, 3707) que se podían usar como producto.

## Prompt 6 – Corregir los hallazgos de Pruebas
Pedido: revisar `main` después de cada merge del grupo y corregir lo que encuentren las pruebas en el backend.
Resultado obtenido:
- PR #11: el traslado graba PRODUCTO = NULL como el legacy (con '' la columna calculada UNIDADPRODUCTO salía distinta a traslados.xlsx) y se rechaza el producto 0.
- PR #15: la pantalla de entradas/salidas recibe la clave del tipo de movimiento; sin ella el combo enviaba "0" y el registro respondía 422.
- Recomendación 5.2 de `docs/PRUEBAS.md` (NULL en otras columnas del traslado): se probó y no se aplicó, porque traslados.xlsx trae '' y el requisito d pide registros como los del Excel.
