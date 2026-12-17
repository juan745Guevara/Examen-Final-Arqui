# Pruebas – SisInventarios (Market Campo Verde)

Responsable: rol 4, Pruebas. Rama actual: `feature/pruebas-409-navegador`.

## 1. Base de datos de pruebas

Las pruebas **nunca usan la base de producción**. `tests/TestCase.php` apunta la conexión a
`storage/firebird/STORE_PRUEBAS.FDB`, o a la ruta de `DB_DATABASE_PRUEBAS` si está definida.
Si la copia no existe, las pruebas de integración se omiten.
Git ignora la carpeta `storage/firebird/`: cada integrante crea su propia copia.

Para crear o renovar la copia con Firebird 3.0 (Windows, Git Bash), reemplaza la clave y las rutas por las tuyas:

```bash
export ISC_USER=SYSDBA ISC_PASSWORD=<clave_sysdba>
G="/c/Program Files/Firebird/Firebird_3_0/gbak.exe"
D="C:/<ruta_del_proyecto>/storage/firebird"

"$G" -b -g "localhost:C:/<ruta>/STORE.FDB" "$D/STORE_PRUEBAS.FBK"   # respaldo (~20 s)
"$G" -rep "$D/STORE_PRUEBAS.FBK" "localhost:$D/STORE_PRUEBAS.FDB"    # restaurar o reemplazar la copia
```

Copia verificada el 17-12-2026: 4 879 filas en CUENTAS y 606 474 en REGISTRO, igual que producción.

## 2. Cómo ejecutar

```bash
php artisan test                          # todas
php artisan test --testsuite=Unit         # sin base de datos
php artisan test --testsuite=Feature      # HTTP y validaciones
php artisan test --testsuite=Integration  # contra STORE_PRUEBAS.FDB (con rollback)
php artisan test --filter Traslado        # un grupo
```


## 3. Estado actual

**262 pruebas PHP: 261 en verde y 1 en rojo** (17-12-2026, sobre main `3174219`). La prueba en rojo es el caso que queda abierto de 5.6 (rol Front):

| Prueba en rojo | Caso |
|---|---|
| `PantallasAlmacenTest::test_cerrar_y_cancelar_no_vuelven_a_una_pagina_que_dio_403` | El usuario pasó antes por una página prohibida (p. ej. `/cuentas`): el botón vuelve ahí y da 403 |

Ya corregidos en main: 5.1 (PRODUCTO NULL), 5.5 (menú), 5.7 (seeder), 5.8 (combo Detalle Mov.) y el caso 1 de 5.6 (pantalla sin página anterior).

**Prueba en navegador (E2E): 5 de 6 pasos OK.** El paso que falla es el mismo caso de 5.6, visto en Chrome. Ver sección 6.

| Suite | Del docente | Nuevas | Total |
|---|---|---|---|
| Unit | 10 clases | 5 clases, 50 pruebas | 15 clases |
| Feature | 5 clases | 4 clases, 45 pruebas | 9 clases |
| Integration | 5 clases | 7 clases, 50 pruebas | 12 clases |
| E2E (Python + Playwright) | – | 1 script, 6 pasos | 1 script |

## 4. Pruebas de los requisitos del examen

| Req. | Archivo | Tipo | Qué verifica |
|---|---|---|---|
| a | `tests/Unit/CifradoLegacyTest.php` | Unit | La tabla se **lee del propio `cifrado.pas`** y se compara carácter por carácter (79 en cada sentido); ejemplos conocidos; ida y vuelta; `;` no es reversible igual que en el legacy; caracteres fuera de la tabla quedan igual; `coincide()` distingue mayúsculas y rechaza vacíos |
| a | `tests/Unit/RolUsuarioLegacyTest.php` | Unit | CATEGORIA → rol sin distinguir mayúsculas; VENDEDOR sin acceso; ADMIN tiene todos los roles; pantalla inicial por rol; la CLAVE no se expone |
| a | `tests/Feature/RolesAccesoTest.php` | Feature | ALMACEN recibe 403 en estado, cuentas y registros; VENDEDOR recibe 403 en todo; ALMACEN y ADMIN entran a movimientos, traslados y buscador; **toda ruta con sesión tiene control de rol** |
| a | `tests/Integration/LoginLegacyTest.php` | Integration | Usuarios temporales en FBUSERSV4 (revertidos): ADMIN va a cuentas, ALMACEN a almacén; clave incorrecta, clave ya cifrada y VENDEDOR no entran; bloqueo tras 5 intentos; el login no modifica FBUSERSV4; los usuarios reales se leen con su rol |
| b, d | `tests/Unit/LineasSalidaEntradaTest.php` | Unit | Las 2 líneas de la Merma son **iguales a `salidas.xlsx`** en todas las columnas; entrada con signos invertidos; suma 0; DETALLE cortado a 64; DUAL propio |
| b, d | `tests/Integration/SalidaEntradaEscrituraTest.php` | Integration | Graba en la copia y compara **cada columna leída de REGISTRO con el archivo `salidas.xlsx`**, incluidas las calculadas por Firebird (UNIDADPRODUCTO); los triggers mueven el stock; varios productos comparten DUAL; sin stock o con un producto inválido no se graba nada; Ñ, tildes y Nº vuelven igual |
| c, d | `tests/Unit/LineasTrasladoTest.php` | Unit | Las 3 líneas son **iguales a `traslados.xlsx`**; DUAL = NOREG de la línea 1; la línea de diferencia sin CANTIDAD ni IGV; con costos distintos cuadra; suma 0 |
| c, d | `tests/Integration/TrasladoEscrituraTest.php` | Integration | Traslado 2080100000053 → 2080100000054 comparado **columna por columna con `traslados.xlsx`**; stock de origen y destino; sin stock o producto inválido no graba nada |
| b, c | `tests/Unit/BuscarProductosTerminosTest.php` | Unit | Términos separados por `;`, sin vacíos ni repetidos, máximo 10 |
| b, c | `tests/Integration/BuscarProductosTest.php` | Integration | Almacén 20801; `ajinomen;gallina` exige ambos términos; código de barras; solo productos del almacén; máximo 50; almacén inexistente da 422 |
| b, c | `tests/Feature/MovimientosTrasladosValidacionTest.php` | Feature | Validación de POST /movimientos, POST /traslados y GET /productos/buscar (422 antes de tocar la base); producto por LINK o NOREG; formato que envía la vista (`tipo`, `movimiento`, `detalle`) |
| b, c | `tests/Feature/PantallasAlmacenTest.php` | Feature | `/movimientos/nuevo` y `/traslados/nuevo`: responsivas, con los campos de `formSalidas.jpg` y `formTraslados.jpg`, buscador con almacén; ALMACEN y ADMIN entran, VENDEDOR no; el menú lleva a ambas; Cerrar/Cancelar no llevan a una pantalla prohibida |
| b, c | `tests/Integration/ProductoAlmacenTest.php` | Integration | Texto = LINK y entero = NOREG, sin ambigüedad; rechaza 593109 y 3707 (ESPRODUCTO = 1 pero no son de un almacén), el almacén mismo e identificadores imposibles; filtro por almacén |
| b, c, d | `tests/Integration/VistasAlmacenEscrituraTest.php` | Integration | Lo que envían `movimientos.js` y `traslados.js` graba **lo mismo que la API**; TURNO 0 y costo de CUENTAS aunque la vista envíe turno y pu; traslado por LINK con almacenes; producto de otro almacén o el mismo producto por LINK y NOREG no graban nada |
| b, c | `tests/Feature/BloqueoConcurrenteTest.php` | Feature | Si Firebird rechaza la operación por bloqueo (deadlock, lock conflict, update conflict), `/movimientos`, `/traslados` y `/ajuste-stock` responden **409** y `/almacen` vuelve con el error; otros errores de base **no** se disfrazan de 409. Ver 5.9 |
| a, b, c, d | `tests/E2E/flujo_almacen.py` | E2E | En Chrome con pantalla de celular (390×844): login ALMACEN, menú sin opciones de ADMIN, salida por Merma con el buscador `ajinomen;gallina`, traslado, Cerrar/Cancelar y consola sin errores de JS. Ver sección 6 |
| a | `tests/Integration/UsuarioAlmacenSeederTest.php` | Integration | El seeder crea ALMACEN.PRUEBA con la clave cifrada legacy (no bcrypt, cabe en VARCHAR(18)); no se duplica; ese usuario entra y solo ve lo de almacén |

Archivos de apoyo: `tests/Unit/ComparaConExcel.php`, `tests/Integration/ExcelLegacy.php` (lee los `.xlsx` de `docs/legacy/`) y `tests/Integration/EscrituraTestCase.php` (transacción que se revierte).

## 5. Hallazgos

### 5.1 Error: el traslado graba `PRODUCTO = ''` y el legacy graba NULL (requisito d). CORREGIDO

- `REGISTRO.UNIDADPRODUCTO` es `COMPUTED BY (UNIDAD||' '||PRODUCTO||'x'||PV)`. Si `PRODUCTO` es NULL, el resultado es NULL.
- En `traslados.xlsx`, `UNIDADPRODUCTO` está vacío: el legacy graba `PRODUCTO = NULL`.
- El web graba `PRODUCTO = ''` y la columna sale `NIU x3.4000`. Los reportes que lean UNIDADPRODUCTO verán datos distintos.
- **Arreglo** (rol Laravel), en `app/Services/Almacen/LineasTraslado.php`: `'PRODUCTO' => null` en vez de `''`. Se probó: con ese cambio pasan las 17 pruebas de traslados.
- Pruebas en rojo: `LineasTrasladoTest::test_producto_es_null_como_en_el_legacy` y `TrasladoEscrituraTest::test_el_traslado_grabado_es_igual_a_traslados_xlsx`.

### 5.2 Recomendación: otras columnas vacías del traslado. DECIDIDO: se dejan en ''

En las 37 548 líneas de almacén (TIPO_SESION 3) de STORE.FDB, `CODIGO_VENDEDOR`, `DNIATIENDE`, `DNIMEDICO`, `RCPNUMOP`,
`REFERENCIA` y `CODIGOSUNAT` nunca valen `''`, siempre NULL. El traslado web las graba con `''`.

- No hay traslados (TIPO_SESION 30) en la base para comprobarlo, y `traslados.xlsx` muestra esas celdas vacías sin distinguir `''` de NULL.
- A diferencia de PRODUCTO (5.1), ninguna columna calculada lo delata: no cambia ningún dato visible.
- Decisión (rol Laravel): mantener `''`. Es opcional y coincide con el Excel.

Corrección en las pruebas: `ComparaConExcel` exigía `CODIGO_VENDEDOR = ''` en el traslado, lo que contradecía esta recomendación.
Ahora una celda vacía del Excel acepta `''` o NULL. Se verificó que las pruebas pasan con las dos opciones.

### 5.3 Datos: CUENTAS.CANTIDAD desfasado en Mermas

En la copia, `CUENTAS.CANTIDAD` de la cuenta 593109 (Mermas) dice 2, pero `SUM(REGISTRO.CANTIDAD)` da 278.
Al grabar una salida el trigger `RECALCULO_R_INSERTAR` la recalcula a 281. No es un error del web; probablemente viene del
bloque de CANTIDAD de `RECALCULO_R_ACTUALIZAR`, que suma MONTO en vez de CANTIDAD (ver `docs/ANALISIS_CLASE_EXAMEN.md`).

### 5.4 Datos: no hay usuarios ALMACEN (resuelto en parte)

FBUSERSV4 tiene 1 usuario ADMIN y 6 VENDEDOR. `database/seeders/UsuarioAlmacenSeeder.php` crea `ALMACEN.PRUEBA` (clave `Bodega2025`) para probar el rol.

### 5.5 Error: el menú no lleva a Entradas/Salidas ni a Traslados (requisitos b y c). CORREGIDO

`resources/views/layouts/app.blade.php` muestra Almacén y Ajuste de stock, pero no `/movimientos/nuevo` ni `/traslados/nuevo`:
desde el celular solo se llega escribiendo la URL. **Arreglo** (rol Front), después del enlace de Ajuste de stock:

```blade
<a href="{{ route('movimientos.create') }}" @class(['activo' => request()->routeIs('movimientos.*')])>Entradas/Salidas</a>
<a href="{{ route('traslados.create') }}" @class(['activo' => request()->routeIs('traslados.*')])>Traslados</a>
```

### 5.6 Error: Cancelar y Cerrar llevan a una pantalla prohibida para ALMACEN. ABIERTO (caso 2)

En `movimientos/create.blade.php` y `traslados/create.blade.php` el botón vuelve a `url()->previous()`. Eso falla en dos casos, comprobados en el servidor:

1. **Sin página anterior:** Laravel devuelve `/` (estado, solo ADMIN). El usuario ALMACEN recibe 403.
2. **Después de un 403:** si ALMACEN abrió un enlace viejo a `/cuentas` (403) y luego la pantalla desde el menú, el botón vuelve a `/cuentas` y otra vez recibe 403.

En main (#18) quedó `url()->previous(auth()->user()?->rutaInicio() ?? route('login'))`: arregla el caso 1, pero el caso 2 sigue fallando (prueba PHP en rojo y paso 5 del E2E). **Arreglo** (rol Front), en ambos archivos:

```php
$urlCancelar = auth()->user()->rutaInicio();   // traslados: $urlCerrar
```

El botón lleva siempre a la pantalla inicial del rol (ALMACEN: `/almacen/nuevo`; ADMIN: `/cuentas`). Se probó: pasan las 10 pruebas de `PantallasAlmacenTest`.

### 5.7 Riesgo (CORREGIDO): `migrate --seed` creaba el usuario de prueba en la base del cliente

`DatabaseSeeder` llamaba a `UsuarioAlmacenSeeder`, aunque el propio seeder dice "nunca en la del cliente":
`php artisan migrate --seed` sobre STORE.FDB real habría creado `ALMACEN.PRUEBA` con una clave conocida.

**Corrección aplicada (rol BD):** `DatabaseSeeder::run()` quedó vacío, con un comentario que indica que el usuario de prueba
se crea solo en la copia de pruebas con `php artisan db:seed --class=UsuarioAlmacenSeeder`. Con `--seed` ya no se crea ningún usuario.

### 5.8 Error: la pantalla de entradas/salidas no puede registrar (requisito b). CORREGIDO (#15)

- `MovimientoController::create` arma los tipos como una lista sin `clave`: `[{cuenta, detalle, naturaleza}]`.
- La vista usa `$t['clave'] ?? $clave`, y `$clave` es la posición en la lista. El combo queda `<option value="0" data-cuenta="593109">Merma</option>`.
- `movimientos.js` envía `tipo: "0"` y `POST /movimientos` responde 422 *"El tipo de movimiento no existe."*: no se puede registrar ninguna entrada ni salida desde la pantalla.

**Arreglo** (rol Laravel), en `app/Http/Controllers/MovimientoController.php`, método `create`:

```php
->map(fn (array $tipo, string $clave) => ['clave' => $clave, 'cuenta' => $tipo['cuenta'], 'detalle' => $tipo['etiqueta'], 'naturaleza' => null])
```

Se probó: con ese cambio pasan las 2 pruebas.
Las pruebas nuevas abren la pantalla, toman el valor real del combo y envían exactamente lo que arma `movimientos.js`,
para que un cambio en la vista o en la API que rompa el contrato se detecte.

### 5.9 Análisis: el 409 por bloqueo casi nunca ocurre con la configuración actual

- Los servicios bloquean el producto con `SELECT ... WITH LOCK` y los controladores responden 409 si Firebird rechaza la operación por bloqueo.
- Se probó con dos conexiones reales a la copia de pruebas: la segunda **no recibe error, espera** hasta que la primera termina. `pdo_firebird` abre las transacciones en modo WAIT sin tiempo límite, y PHP 8.4 no permite configurar un `LOCK TIMEOUT`.
- En la práctica, dos usuarios que mueven el mismo producto a la vez quedan en fila: el segundo espera y luego graba con el stock ya actualizado. No hay doble descuento. El 409 solo aparece en un deadlock real: dos entradas/salidas con los mismos productos en orden inverso (A, B y B, A) al mismo tiempo, porque `RegistrarMovimiento` bloquea en el orden del formulario. Los traslados no llegan a eso, porque `RegistrarTraslado` bloquea siempre el identificador menor primero.
- Por eso `BloqueoConcurrenteTest` simula el error de Firebird (los controladores lo reconocen por el texto `lock conflict`, `deadlock` o `update conflicts`) con un mock en lugar de forzarlo con dos conexiones.
- **No requiere cambios.** Si el equipo quiere que el segundo usuario reciba 409 en vez de esperar, habría que ejecutar `SET TRANSACTION NO WAIT` o `LOCK TIMEOUT n` al iniciar la transacción (rol Laravel). Es opcional.

## 6. Prueba en navegador (E2E)

`tests/E2E/flujo_almacen.py` usa Playwright con Chrome en pantalla de celular (390×844) y **graba de verdad**, así que se ejecuta sobre una copia aparte y un servidor aparte, nunca sobre `C:/UNAS/STORE.FDB`.

```bash
pip install playwright                     # usa el Chrome instalado, no descarga Chromium
export ISC_USER=SYSDBA ISC_PASSWORD=...
D="C:/UNAS/Examen-Final-Arqui/storage/firebird"
gbak -rep "$D/STORE_PRUEBAS.FBK" "localhost:$D/STORE_E2E_PRUEBAS.FDB"
DB_DATABASE="$D/STORE_E2E_PRUEBAS.FDB" php artisan db:seed --class=UsuarioAlmacenSeeder
cd public && DB_DATABASE="$D/STORE_E2E_PRUEBAS.FDB" php -S 127.0.0.1:8001 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
python tests/E2E/flujo_almacen.py --url http://127.0.0.1:8001    # en otra terminal
```

El servidor se levanta desde `public/` porque el router de Laravel busca `index.php` en el directorio actual. Las capturas quedan en `storage/logs/e2e/` (no se suben).

Resultado del 17-12-2026:

| Paso | Resultado |
|---|---|
| 1. Login legacy `almacen.prueba` | OK, entra a `/almacen/nuevo` |
| 2. Menú de ALMACEN | OK: Entradas/Salidas, Traslados y Ajuste de stock; sin Cuentas, Registro ni Estado |
| 3. Salida por Merma con el buscador `ajinomen;gallina` | OK, DUAL 628087 |
| 4. Traslado 2080100000053 → 2080100000054 | OK, DUAL 628090 |
| 5. Cerrar/Cancelar después de un 403 | **FALLA**: `#tras-cerrar` vuelve a `/cuentas` (403). Es 5.6, caso 2 |
| 6. Consola sin errores de JavaScript | OK |

Comprobado en la copia E2E con isql: la salida tiene 2 líneas (TIPO_SESION 3, cuentas 593109 y 2080100000053) y el traslado 3 líneas (TIPO_SESION 30). En ambas operaciones la suma de MONTO por DUAL es 0. El generador `GENNROREG` de la base real siguió en 628086, así que la base real no se tocó.
