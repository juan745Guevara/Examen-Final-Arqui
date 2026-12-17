# SisInventarios – Market Campo Verde

**Examen Final – Arquitectura de Software (FIIS – UNAS)** · Grupo A · 17-12-2026 · Docente: Ing. Hubel Solis Bonifacio

| Integrante | Rol |
|---|---|
| Quispe Chavez, Miguel Andy | 1. Base de datos y arquitectura (`docs/ARQUITECTURA.md`, `docs/BASE_DATOS.md`, `database/`) |
| López González, Lourdes Xiomara | 2. Frontend (pantallas Blade responsivas, buscador modal, menú por rol) |
| Guevara Cuchilla, Juan Alfredo | 3. Laravel backend (login legacy y roles, entradas/salidas, traslados, buscador) |
| Dávila Isidro, Cristopher Leandro | 4. Pruebas unitarias, de integración y E2E (`tests/`, `docs/PRUEBAS.md`) |

Sistema de inventario web para **Market Campo Verde** (Laravel 12, arquitectura por capas / MVC) sobre la base Firebird 3.0 legacy `STORE.FDB` (ODS 12, WIN1252).
Interfaz responsiva para celular, tablet y PC (Android, iOS, Windows y Linux).

Cubre los cuatro requisitos del examen:

| Req. | Qué hace | Dónde |
|---|---|---|
| a | Login con el usuario y la clave del sistema anterior (FBUSERSV4, cifrado de `cifrado.pas`); ADMIN ve todo, ALMACEN solo almacén | `/login` |
| b | Entradas y salidas (formSalidas) desde celular o tablet, con buscador por almacén | `/movimientos/nuevo` |
| c | Traslados entre productos/almacenes (formTraslados) | `/traslados/nuevo` |
| d | Registros en REGISTRO idénticos a los del legacy (`salidas.xlsx`, `traslados.xlsx`) | probado en `tests/` |

Documentación: [arquitectura](docs/ARQUITECTURA.md) · [capturas](docs/capturas/) · [base de datos](docs/BASE_DATOS.md) · [diccionario](docs/DICCIONARIO_DATOS.md) · [plan del examen](docs/PLAN_EXAMEN.md) · [pruebas](docs/PRUEBAS.md).

## Requisitos

- PHP 8.3 o 8.4 con `extension=pdo_firebird` habilitada en `php.ini`
- `fbclient.dll` junto a `php.exe` (o en el `PATH`), de la misma arquitectura (x64)
- Servidor Firebird 3.0 con acceso a `STORE.FDB`
- Composer 2

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura la conexión en `.env`:

```dotenv
DB_CONNECTION=firebird
DB_HOST=localhost
DB_PORT=3050
DB_DATABASE="C:/ruta/STORE.FDB"   # o el alias registrado en Firebird, p. ej. "STOREF.FDB"
DB_USERNAME=SYSDBA
DB_PASSWORD=tu_clave
DB_CHARSET=UTF8
```

`STORE.FDB` ya contiene metadata y datos: **no hay migraciones** (no se crean ni alteran tablas legacy).
El único seeder es `UsuarioAlmacenSeeder`, que crea un usuario de prueba con rol ALMACEN (la base del cliente no trae ninguno).
Ejecutarlo **solo en una copia** de la base, nunca en la del cliente:

```bash
php artisan db:seed --class=UsuarioAlmacenSeeder   # usuario ALMACEN.PRUEBA, clave Bodega2025
```

`php artisan db:seed` sin `--class` no crea nada.

### Login (usuarios del sistema anterior)

Se ingresa con el usuario y la clave del sistema legacy, tabla **FBUSERSV4** (`NICK` + `CLAVE`). No se usa bcrypt ni la tabla `users`:

- `App\Support\CifradoLegacy` es el port de `docs/legacy/cifrado.pas` (sustitución carácter por carácter). La clave es válida si `encriptar(clave) === CLAVE`.
- `App\Auth\LegacyUserProvider` (driver `legacy` en `config/auth.php`) busca por `NICK` sin distinguir mayúsculas. La clave sí las distingue.
- `App\Models\UsuarioLegacy` es de solo lectura: el web no crea ni cambia usuarios. No hay «mantener la sesión iniciada», porque FBUSERSV4 no tiene dónde guardar el token.
- Bloqueo de un minuto tras 5 intentos fallidos.

**Roles** (`FBUSERSV4.CATEGORIA`, middleware `rol`):

| Rol | Acceso |
|---|---|
| ADMIN | Todo |
| ALMACEN | Entradas/salidas, traslados, ajuste de stock, almacén y buscador |
| Otra categoría | No puede ingresar al web |

El menú muestra solo las opciones del rol (en celular, como botón desplegable). Los botones Cancelar y Cerrar llevan siempre a la pantalla inicial del rol (ADMIN: `/cuentas`; ALMACEN: `/almacen/nuevo`).

Las categorías de cada rol se configuran en `config/inventario.php` (`ROLES_ADMIN`, `ROLES_ALMACEN`, separadas por coma) por si el legacy usa otros nombres.

Sesión y caché usan archivos (`SESSION_DRIVER=file`, `CACHE_STORE=file`) y las colas son síncronas, para no crear tablas en la base.

## Uso

```bash
php artisan serve
```

Rol ADMIN:

- `/` muestra el estado de la conexión con Firebird.
- `/estado` devuelve el mismo estado en JSON (200 si conecta, 503 si no).
- `/cuentas` lista productos y cuentas contables (tabla CUENTAS) con búsqueda por descripción, código o LINK.
- `/cuentas/{NOREG}` muestra la ficha, sus subcuentas y sus movimientos.
- `/registros` lista los movimientos (tabla REGISTRO), por defecto de los últimos 30 días, con filtros de fecha, documento (NUMOP) y detalle.
- `/registros/{NOREG}` muestra un movimiento y las demás líneas de su operación (mismo DUAL).

Rol ALMACEN (y ADMIN):

- `/movimientos/nuevo` registra **entradas y salidas** (formSalidas). `POST /movimientos` responde JSON: 201 con el DUAL, 422 si falla la validación o el stock, 409 si otro usuario bloquea el producto.
- `/traslados/nuevo` registra **traslados** (formTraslados). `POST /traslados` responde igual (201 / 422 / 409).
- Buscador modal (Buscador.jpg) en ambas pantallas: `GET /almacenes` (hijos de la cuenta 208) y `GET /productos/buscar?almacen=20801&q=ajinomen;gallina` (todos los términos separados por `;` deben cumplirse; máximo 50 resultados).
- `/ajuste-stock` ajusta el stock por conteo físico (contrapartida 3707).
- `/almacen/nuevo` es la pantalla de almacén del proyecto base (formato de la siguiente sección).

### Modelo de datos

- `CUENTAS.LINK` es el código único; `CUENTAS.ULINK` es el LINK del padre (plan de cuentas jerárquico). Los productos tienen `ESPRODUCTO = 1`.
- `REGISTRO.ULINK` apunta a `CUENTAS.LINK`. `REGISTRO.DUAL` agrupa las líneas de una operación.
- `CUENTAS.MONTO` y `CUENTAS.CANTIDAD` (saldo y stock) los recalculan los triggers `RECALCULO_*`.
- Los modelos `Cuenta` y `Registro` son **de solo lectura** (trait `SoloLectura`). La única escritura es la de almacén, por `App\Services\Almacen\RegistrarMovimiento`.
- `REGISTRO.FECHADETALLE` y `REGISTRO.UNIDADPRODUCTO` son columnas calculadas (`COMPUTED BY`): no se insertan.
- `TIPO_SESION` (comentario de la columna en la BD): 0 sistema, 1 caja, 2 venta, 3 almacén, 4 recepción, 5 liquidación, 6 bancos, 7 exportación, 8 cierre, 9 descuentos, 10 otros. Con dos dígitos, la unidad es el punto de venta (21 = venta en PV 1; 30 = traslado de almacén).

### Entradas, salidas y traslados (requisitos b, c y d)

Se graban con el mismo formato que el legacy (`docs/legacy/salidas.xlsx` y `traslados.xlsx`). Detalle completo en [docs/BASE_DATOS.md](docs/BASE_DATOS.md), sección 4.

| | Entradas / salidas (`RegistrarSalidaEntrada`) | Traslados (`RegistrarTraslado`) |
|---|---|---|
| Líneas | 2 por producto: contrapartida y `Stock ...` | 3: `TRASLADO A`, `TRASLADO DE` y `Dif. por traslado...` |
| `TIPO_SESION` | 3 | 30 |
| `DUAL` | `GEN_ID(GENNROREG,1)` propio | `NOREG` de la línea 1 |
| Contrapartida | La del tipo del combo "Detalle Mov." (`config/inventario.php`, `movimientos`; Merma = 593109) | La línea de diferencia va a la cuenta destino |
| `DETALLE` | `<Tipo> <glosa> Doc Nº<doc>; <cant> <unidad> <código>;`, cortado a 64 | Detalle del producto destino / origen |

En ambos casos la suma de `MONTO` por `DUAL` es 0, todo va en una transacción y cada producto se bloquea con `SELECT ... WITH LOCK`.
Para agregar un tipo de movimiento basta con una entrada en `config/inventario.php` (`movimientos`).

### Movimientos de almacén del proyecto base (`/almacen/nuevo`)

Graban en REGISTRO con el mismo formato que el sistema actual (`TIPO_SESION = 3`, `TIPOOPERACION = 0`).
Cada producto genera dos líneas que suman cero, unidas por `DUAL` (tomado de `GENNROREG`):

| Tipo | Línea contrapartida (cuenta 5932) | Línea del producto |
|---|---|---|
| Salida | `Salidas  5 NIU <código>;` CANTIDAD +5 | `Stock Salidas  5 NIU <código>;` CANTIDAD −5 |
| Sobrante | `Sobrantes  5 NIU <código>;` CANTIDAD −5 | `Stock Sobrantes  -5.00 NIU <código>;` CANTIDAD +5 |

El costo es el `PC` actual del producto. Los triggers actualizan stock y saldos.
Toda la operación va en una transacción y bloquea cada producto (`WITH LOCK`): si un producto falla, no se graba nada.
Por defecto no se permite dejar stock negativo (`INVENTARIO_PERMITIR_STOCK_NEGATIVO=true` para permitirlo). Ver `config/inventario.php`.

### Transacciones con pdo_firebird

Con PHP 8.2/8.3, `PDO::beginTransaction()` en modo autocommit **no aísla nada**: cada sentencia se confirma al instante y `rollBack()` no deshace.
`App\Database\FirebirdConnection` (registrada en `AppServiceProvider`) apaga el autocommit durante cada transacción y lo restaura al terminar.
`tests/Integration/FirebirdTransaccionesTest` verifica que el rollback funcione.

### Charset

Las columnas están en WIN1252. Mantén `DB_CHARSET=UTF8`: Firebird convierte el texto y el navegador recibe UTF-8.
Con `DB_CHARSET=WIN1252`, las tildes y la ñ se ven como `�`.

Para nuevas tablas, hereda de `App\Models\FirebirdModel` y declara `$table` y `$primaryKey` con los nombres reales (en MAYÚSCULAS).

## Pruebas

262 pruebas PHPUnit en verde y una prueba en navegador (6 de 6 pasos). Detalle por requisito, hallazgos y resultados en [docs/PRUEBAS.md](docs/PRUEBAS.md).

```bash
php artisan test                          # todas
php artisan test --testsuite=Unit         # sin base de datos
php artisan test --testsuite=Feature      # HTTP, roles y validaciones
php artisan test --testsuite=Integration  # contra la copia STORE_PRUEBAS.FDB (con rollback)
```

Las pruebas **nunca usan la base de producción**: apuntan a una copia en `storage/firebird/STORE_PRUEBAS.FDB`
(o a la ruta de `DB_DATABASE_PRUEBAS`). Las pruebas de escritura además verifican que el nombre contenga `PRUEBAS`
y revierten todo al terminar. Si la copia no existe, las pruebas de integración se omiten.

Para crear o renovar la copia (con la contraseña de SYSDBA en `ISC_PASSWORD`):

```bash
set ISC_USER=SYSDBA
set ISC_PASSWORD=tu_clave
"C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -b -g localhost:C:/ruta/STORE.FDB storage/firebird/STORE_PRUEBAS.FBK
"C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -rep storage/firebird/STORE_PRUEBAS.FBK localhost:C:/ruta/del/proyecto/storage/firebird/STORE_PRUEBAS.FDB
```

La prueba en navegador (`tests/E2E/flujo_almacen.py`, Python + Playwright con Chrome en pantalla de celular) graba de verdad:
se ejecuta sobre otra copia (`STORE_E2E_PRUEBAS.FDB`) y otro servidor. Pasos en [docs/PRUEBAS.md](docs/PRUEBAS.md), sección 6.

No se suben `.env`, `vendor/`, `*.FDB` ni `*.FBK`.

## Capturas

| Pantalla | Captura |
|---|---|
| Entradas / salidas | [salidas.png](docs/capturas/salidas.png) · [celular](docs/capturas/salidas-celular.png) |
| Traslados | [traslados.png](docs/capturas/traslados.png) |
| Buscador por almacén y `;` | [buscador.png](docs/capturas/buscador.png) |
| Menú del rol ALMACEN | [menu-almacen.png](docs/capturas/menu-almacen.png) · [celular](docs/capturas/menu-celular.png) |

## Estructura del repositorio

| Carpeta | Contenido |
|---|---|
| `app/` | Controladores, servicios de dominio (`Services/Almacen`), login legacy (`Auth`, `Support/CifradoLegacy`), middleware de roles |
| `resources/views/`, `public/` | Pantallas Blade, CSS y JS (sin Node/Vite) |
| `database/sql/` | Consultas SQL de apoyo y verificación (solo SELECT) |
| `database/seeders/` | `UsuarioAlmacenSeeder` (usuario de prueba, solo en copias) |
| `tests/` | Unit, Feature, Integration y E2E |
| `docs/` | Arquitectura, base de datos, diccionario de datos, DDL, pruebas, capturas y requerimientos (`docs/legacy/`, enunciado) |
| `prompts/` | Prompts usados con el agente de IA por rol |

## Uso de IA

El desarrollo se hizo con un agente de IA (Claude Code) siguiendo el formato del curso (rol, contexto, tarea, restricciones, resultado), una etapa por prompt y un commit por etapa. El contexto común del proyecto está en `CLAUDE.md` y los prompts de cada rol en `prompts/`.

## Producción (hosting barato)

```bash
composer install --no-dev --optimize-autoloader --classmap-authoritative
php artisan optimize
```

Con OPcache activado, `APP_DEBUG=false` y sesión/caché en archivo. Justificación y demás medidas en [docs/ARQUITECTURA.md](docs/ARQUITECTURA.md), sección 7.
