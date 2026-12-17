# Pruebas – SisInventarios (Market Campo Verde)

Responsable: rol 4, Pruebas. Rama: `feature/pruebas`.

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

## 3. Estado actual (main en `c0d7b5d`)

**117 pruebas en verde (412 aserciones), 47 s.**

| Suite | Clases | Qué cubren |
|---|---|---|
| Unit | AjustarStock, CuentaModelo, EstadoBaseDatos, FirebirdConfiguracion, FirebirdGramatica, FirebirdSchemaGrammar, Formato, LineasMovimiento, RegistroModelo, TipoSesion | Lógica sin base de datos |
| Feature | AjusteStockValidacion, AlmacenValidacion, EstadoController, Login, ValidacionFiltros | Rutas, validación de formularios, login |
| Integration | AjusteStockEscritura, AlmacenEscritura, CuentasRegistro, FirebirdConexionReal, FirebirdTransacciones | Escritura real en la copia y rollback |

## 4. Casos pendientes (requerimientos del examen)

Ninguna de las clases nuevas tiene pruebas todavía.

| # | Req. | Clase bajo prueba | Tipo | Caso | Estado |
|---|---|---|---|---|---|
| 1 | a | `App\Support\CifradoLegacy` | Unit | Cifrar y descifrar devuelve la clave original; ejemplos de la tabla de `cifrado.pas`; caracteres fuera de la tabla quedan igual | Pendiente |
| 2 | a | `App\Auth\LegacyUserProvider` | Integration | Usuario de FBUSERSV4 con clave correcta entra; con clave incorrecta no entra | Pendiente |
| 3 | a | `App\Http\Middleware\VerificarRol` | Feature | ADMIN entra a todo; ALMACEN solo a ajuste de stock, traslados y almacén; ALMACEN recibe 403 en cuentas y registros | Pendiente |
| 4 | b, d | `LineasSalidaEntrada` | Unit | Salida (Merma) = 2 líneas como `salidas.xlsx`: contrapartida +n, producto −n, prefijo "Stock ", TIPO_SESION 3, DETALLE ≤ 64 caracteres | Pendiente |
| 5 | b, d | `LineasSalidaEntrada` | Unit | Entrada = mismas líneas con signos invertidos; suma de MONTO = 0 | Pendiente |
| 6 | b, d | `RegistrarSalidaEntrada` | Integration | Graba en la copia, DUAL propio de GENNROREG, varias líneas por documento, rollback si un producto falla | Pendiente |
| 7 | c, d | `LineasTraslado` | Unit | 3 líneas como `traslados.xlsx`: origen −, destino +, diferencia con CANTIDAD NULL; DUAL = NOREG de la línea 1; TIPO_SESION 30; suma 0 | Pendiente |
| 8 | c | `RegistrarTraslado` | Integration | Origen ≠ destino, stock suficiente en el origen, rollback | Pendiente |
| 9 | b, c | `BuscarProductos` | Integration | Términos separados por `;` (todos deben cumplirse), filtro por almacén, ESPRODUCTO = 1 | Pendiente |
