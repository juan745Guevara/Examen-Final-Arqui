# SisInventarios

Sistema de inventario web (Laravel 12, MVC) sobre la base Firebird `store.fdb`.
Interfaz responsiva para navegadores de Android, iOS, Windows y Linux.

## Requisitos

- PHP 8.3 con `extension=pdo_firebird` habilitada en `php.ini`
- `fbclient.dll` junto a `php.exe` (o en el `PATH`), de la misma arquitectura (x64)
- Servidor Firebird (2.5, 3.0 o 4.0) con acceso a `store.fdb`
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
DB_DATABASE="C:/Ecorsasoft/STORE.FDB"
DB_USERNAME=SYSDBA
DB_PASSWORD=tu_clave
DB_CHARSET=UTF8
```

`store.fdb` ya contiene metadata y datos. Las únicas migraciones son las del login (tablas `users` y `migrations`):

```bash
php artisan migrate --seed   # crea las tablas y el usuario ADMIN (clave inicial Abcd1234$)
```

### Login

Todo el sistema exige sesión (middleware `auth` de Laravel). El ingreso es por `username` + contraseña en `/login`,
con bloqueo de un minuto tras 5 intentos fallidos y opción «Mantener la sesión iniciada».
El usuario no distingue mayúsculas (se guarda en mayúsculas, como `NICK`); la contraseña sí.

En Firebird 2.5, la gramática de esquema del paquete no funciona con Laravel 12. `App\Database\Schema\FirebirdSchemaGrammar`
la reemplaza: los `id` autoincrementales se crean con generador + trigger (`GEN_USERS_ID`, `TRG_USERS_ID_BI`) e
`insertGetId` usa `INSERT ... RETURNING`.
Sesión y caché usan archivos (`SESSION_DRIVER=file`, `CACHE_STORE=file`) y las colas son síncronas, para no crear tablas en la base.

## Uso

```bash
php artisan serve
```

- `/` muestra el estado de la conexión con Firebird.
- `/estado` devuelve el mismo estado en JSON (200 si conecta, 503 si no).
- `/cuentas` lista productos y cuentas contables (tabla CUENTAS) con búsqueda por descripción, código o LINK.
- `/cuentas/{NOREG}` muestra la ficha, sus subcuentas y sus movimientos.
- `/registros` lista los movimientos (tabla REGISTRO), por defecto de los últimos 30 días, con filtros de fecha, documento (NUMOP) y detalle.
- `/registros/{NOREG}` muestra un movimiento y las demás líneas de su operación (mismo DUAL).

### Modelo de datos

- `CUENTAS.LINK` es el código único; `CUENTAS.ULINK` es el LINK del padre (plan de cuentas jerárquico). Los productos tienen `ESPRODUCTO = 1`.
- `REGISTRO.ULINK` apunta a `CUENTAS.LINK`. `REGISTRO.DUAL` agrupa las líneas de una operación.
- `CUENTAS.MONTO` y `CUENTAS.CANTIDAD` (saldo y stock) los recalculan los triggers `RECALCULO_*`.
- Los modelos `Cuenta` y `Registro` son **de solo lectura** (trait `SoloLectura`). La única escritura es la de almacén, por `App\Services\Almacen\RegistrarMovimiento`.
- `REGISTRO.FECHADETALLE` y `REGISTRO.UNIDADPRODUCTO` son columnas calculadas (`COMPUTED BY`): no se insertan.
- `TIPO_SESION`: 0 sistema, 1 caja, 2 venta, 3 almacén, 4 servicios inicial, 5 liquidación, 7 carga inicial. Con dos dígitos, la unidad es el punto de venta (21 = venta en PV 1).

### Movimientos de almacén (`/almacen/nuevo`)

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

```bash
php artisan test                          # todas
php artisan test --testsuite=Unit         # sin base de datos
php artisan test --testsuite=Integration  # contra store.fdb real (solo lectura)
```

Las pruebas **nunca usan la base de producción**: apuntan a una copia en `storage/firebird/STORE_PRUEBAS.FDB`
(o a la ruta de `DB_DATABASE_PRUEBAS`). Las pruebas de escritura además verifican que el nombre contenga `PRUEBAS`
y revierten todo al terminar. Si la copia no existe, las pruebas de integración se omiten.

Para crear o renovar la copia (con la contraseña de SYSDBA en `ISC_PASSWORD`):

```bash
set ISC_USER=SYSDBA
set ISC_PASSWORD=tu_clave
"C:\Program Files\Firebird\Firebird_2_5\bin\gbak.exe" -b -g localhost:C:/Ecorsasoft/STORE.FDB storage/firebird/STORE_PRUEBAS.FBK
"C:\Program Files\Firebird\Firebird_2_5\bin\gbak.exe" -rep storage/firebird/STORE_PRUEBAS.FBK localhost:C:/laragon/www/Examen-Final-Arqui/storage/firebird/STORE_PRUEBAS.FDB
```
