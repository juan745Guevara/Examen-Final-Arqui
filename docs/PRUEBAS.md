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


## 3. Estado actual

**221 pruebas: 219 en verde y 2 en rojo** (1 498 aserciones, 57 s). Las 2 en rojo muestran un error real del traslado (ver sección 5).

| Suite | Antes | Nuevas | Total |
|---|---|---|---|
| Unit | 10 clases | 5 clases, 50 pruebas | 15 clases |
| Feature | 5 clases | 2 clases, 22 pruebas | 7 clases |
| Integration | 5 clases | 4 clases, 32 pruebas | 9 clases |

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
| b, c | `tests/Feature/MovimientosTrasladosValidacionTest.php` | Feature | Validación de POST /movimientos, POST /traslados y GET /productos/buscar (422 antes de tocar la base) |

Archivos de apoyo: `tests/Unit/ComparaConExcel.php`, `tests/Integration/ExcelLegacy.php` (lee los `.xlsx` de `docs/legacy/`) y `tests/Integration/EscrituraTestCase.php` (transacción que se revierte).

## 5. Hallazgos

### 5.1 Error: el traslado graba `PRODUCTO = ''` y el legacy graba NULL (requisito d)

- `REGISTRO.UNIDADPRODUCTO` es `COMPUTED BY (UNIDAD||' '||PRODUCTO||'x'||PV)`. Si `PRODUCTO` es NULL, el resultado es NULL.
- En `traslados.xlsx`, `UNIDADPRODUCTO` está vacío: el legacy graba `PRODUCTO = NULL`.
- El web graba `PRODUCTO = ''` y la columna sale `NIU x3.4000`. Los reportes que lean UNIDADPRODUCTO verán datos distintos.
- **Arreglo** (rol Laravel), en `app/Services/Almacen/LineasTraslado.php`: `'PRODUCTO' => null` en vez de `''`. Se probó: con ese cambio pasan las 17 pruebas de traslados.
- Pruebas en rojo: `LineasTrasladoTest::test_producto_es_null_como_en_el_legacy` y `TrasladoEscrituraTest::test_el_traslado_grabado_es_igual_a_traslados_xlsx`.

### 5.2 Recomendación: otras columnas vacías del traslado

En las 37 548 líneas de almacén (TIPO_SESION 3) de STORE.FDB, estas columnas **nunca** valen `''`, siempre NULL:
`CODIGO_VENDEDOR`, `DNIATIENDE`, `DNIMEDICO`, `RCPNUMOP`, `REFERENCIA`, `CODIGOSUNAT`.
El traslado web las graba con `''`. El Excel no permite distinguirlo, pero conviene grabarlas como NULL.
`RESPONSABLE` y `NUMOP` sí aparecen con `''` en el legacy.

### 5.3 Datos: CUENTAS.CANTIDAD desfasado en Mermas

En la copia, `CUENTAS.CANTIDAD` de la cuenta 593109 (Mermas) dice 2, pero `SUM(REGISTRO.CANTIDAD)` da 278.
Al grabar una salida el trigger `RECALCULO_R_INSERTAR` la recalcula a 281. No es un error del web; probablemente viene del
bloque de CANTIDAD de `RECALCULO_R_ACTUALIZAR`, que suma MONTO en vez de CANTIDAD (ver `docs/ANALISIS_CLASE_EXAMEN.md`).

### 5.4 Datos: no hay usuarios ALMACEN

FBUSERSV4 tiene 1 usuario ADMIN y 6 VENDEDOR. Ningún usuario real puede entrar con rol ALMACEN hasta que exista uno con esa CATEGORIA,
o se agregue su categoría en `ROLES_ALMACEN` (`config/inventario.php`). Las pruebas usan usuarios temporales.
