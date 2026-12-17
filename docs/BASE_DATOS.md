# BASE DE DATOS – STORE.FDB (Firebird 3.0) · Market Campo Verde

Resumen de lo que el sistema web necesita saber de la base legacy. Detalle completo en `DICCIONARIO_DATOS.md` y `store_ddl.sql`; consultas de apoyo en `database/sql/consultas_examen.sql` (solo `SELECT`).

> **Regla de oro:** no se crean ni alteran tablas legacy, no hay migraciones sobre ellas. El sistema web **solo lee** `CUENTAS` y `FBUSERSV4` y **solo inserta** en `REGISTRO`.

Datos generales: dialecto 3, charset WIN1252, 108 tablas, sin `FOREIGN KEY` declaradas (las relaciones son lógicas por `LINK`/`ULINK`/`DUAL`).

## 1. Tablas usadas

### 1.1 CUENTAS – plan de cuentas y catálogo de productos
| Campo | Uso |
|-------|-----|
| `NOREG` | PK (INTEGER). |
| `LINK` | Código **único** de la cuenta (p. ej. `2080100000053`). Es lo que `REGISTRO.ULINK` referencia. |
| `ULINK` | `LINK` de la cuenta padre. Los almacenes cuelgan de `'208'` (p. ej. `'20801'` = Market Campo Verde); los productos de un almacén tienen `ULINK = '<almacén>'`. |
| `ESPRODUCTO` | `1` = producto; `0`/`NULL` = cuenta contable. |
| `DETALLE` | Nombre (VARCHAR 128); se usa en el buscador y en los textos de `DETALLE` de los traslados. |
| `PRODUCTO` | Código de barras/EAN (puede repetirse por lotes). |
| `UNIDAD` | Unidad UN/ECE (`NIU`, …). |
| `PC` / `PV` | Precio de costo / precio de venta. |
| `CANTIDAD` | **Stock**: lo recalculan los triggers. |
| `MONTO` | **Saldo**: lo recalculan los triggers. |

Jerarquía: `208` (almacenes) → `20801` (Market Campo Verde) → productos `208010000xxxx`. Las cuentas contrapartida (`5932`, `3707`, `593109`, …) no empiezan con `208`.

### 1.2 REGISTRO – movimientos (partida doble)
Tabla de **solo inserción** para el sistema web. Cada operación son varias líneas unidas por `DUAL`.

| Campo | Notas |
|-------|-------|
| `NOREG` | PK. `SELECT GEN_ID(GENNROREG,1) FROM RDB$DATABASE`, uno por línea. |
| `DUAL` | Agrupa las líneas de una operación. **La suma de `MONTO` por `DUAL` debe ser 0.** |
| `ULINK` | Cuenta afectada (= `CUENTAS.LINK`). **Nunca nulo**: lo usa el trigger. |
| `CANTIDAD` | Variación de stock (+ entra, − sale); `NULL` si la línea solo mueve valor. |
| `MONTO` | Importe con signo. |
| `TIPO_SESION` | `3` = almacén (entradas/salidas/ajustes) · `30` = traslados. |
| `FECHADETALLE`, `UNIDADPRODUCTO` | `COMPUTED BY`: **no se insertan**. |
| `DETALLE` | VARCHAR(250), pero el legacy lo corta a **64 caracteres**. |

### 1.3 FBUSERSV4 – usuarios del sistema anterior
PK `NICK` (VARCHAR 32) · `CLAVE` VARCHAR(18) cifrada con `docs/legacy/cifrado.pas` (sustitución carácter a carácter; sin bcrypt) · `CATEGORIA` VARCHAR(24) = **rol** (`ADMIN`, `ALMACEN`) · `PERMISOS` · `NOMBRE`, `APELLIDOPAT`, `APELLIDOMAT`, `DNI`, `TURNO`, `PUNTO_VENTA`.
Validación del login (en PHP): `encriptasimple2(clave_ingresada) === trim(CLAVE)`. Solo lectura. Verificar con la consulta 1 de `consultas_examen.sql` cómo están escritos los roles reales.

## 2. Triggers `RECALCULO_*`

Hay 6 triggers de recálculo (más los de otras tablas): `RECALCULO_R_INSERTAR / _ACTUALIZAR / _BORRADO` sobre `REGISTRO` y `RECALCULO_C_INSERTAR / _ACTUALIZAR / _BORRADO` sobre `CUENTAS`.

`RECALCULO_R_INSERTAR` (AFTER INSERT en `REGISTRO`), para la cuenta `NEW.ULINK`:
- Si `NEW.CANTIDAD IS NULL` → `CUENTAS.MONTO = SUM(REGISTRO.MONTO)` de esa cuenta (no toca el stock). Es el caso de la línea "Dif. por traslado".
- Si no → `CUENTAS.MONTO = SUM(MONTO)` y `CUENTAS.CANTIDAD = SUM(CANTIDAD)`.

Consecuencias para el sistema web:
1. El stock es **siempre la suma de `REGISTRO.CANTIDAD`** de esa cuenta; **nunca** se hace `UPDATE CUENTAS SET CANTIDAD/MONTO`.
2. Al insertar una línea el trigger bloquea/actualiza la fila de `CUENTAS`; por eso las operaciones deben ser **cortas, en una transacción**, y leer el producto con `SELECT … WITH LOCK` para evitar conflictos con el legacy.
3. Un `INSERT` con `ULINK` inexistente no falla, pero no actualiza ninguna cuenta: validar antes que la cuenta existe.
4. Comprobación: `CUENTAS.CANTIDAD` debe ser igual a `SUM(REGISTRO.CANTIDAD)` (consulta 5d).

## 3. Generador `GENNROREG`

- `CREATE SEQUENCE GENNROREG`: fuente de `NOREG` (y de `DUAL` en salidas). Creciente, **no consecutivo** (se pierden valores si hay rollback; es normal).
- Uso: `SELECT GEN_ID(GENNROREG, 1) FROM RDB$DATABASE` dentro de la misma transacción de la operación. Nunca calcular `MAX(NOREG)+1`, porque el legacy escribe a la vez en la misma tabla.
- Nombre configurado en `config/inventario.php` (`generador`).

## 4. Reglas de compatibilidad (requisito d)

Fuente: `docs/legacy/salidas.xlsx` (Merma) y `docs/legacy/traslados.xlsx`. El sistema web debe producir **las mismas filas** que el legacy.

### 4.1 Salidas y entradas – 2 líneas por producto

Ejemplo del Excel: Merma de 4 NIU, producto `2080100000005` (código `7401005914546`), costo 1.2, doc `123456`, usuario `SYSDBA`.

| Campo | Línea 1 – contrapartida | Línea 2 – producto |
|-------|--------------------------|--------------------|
| NOREG | 642953 | 642954 |
| DETALLE | `Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 7401005914546;` | `Stock Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 74010059` (cortado a 64) |
| ULINK | `593109` (cuenta del tipo de movimiento) | `2080100000005` (producto) |
| DUAL | 642952 | 642952 |
| CANTIDAD | **+4** | **−4** |
| PC = PV | 1.2 | 1.2 |
| MONTO | **+4.8** | **−4.8** |
| UNIDAD / PRODUCTO | `NIU` / `7401005914546` | `NIU` / `7401005914546` |

Comunes: `TIPO_SESION = 3`, `TURNO = 0`, `CALCULO = 0`, `CANCELADO = 0`, `NICK = CODIGO_VENDEDOR = usuario`, `RESPONSABLE` y `NUMOP` vacíos.
Columnas que el legacy deja **NULL**: `RESTO`, `IGV`, `PU`, `PU_OR`, `SUBTOTAL`, `ITEM`, `ESPRODUCTO`, `TIPOOPERACION` y las demás no listadas.

Reglas:
- `DETALLE` = `"<Tipo> <glosa> Doc Nº<doc>; <cant> <unidad> <código>;"`; la línea del producto lleva el prefijo `Stock ` y ambos se cortan a **64 caracteres**.
- **`DUAL` es un `GEN_ID` propio**, pedido antes de las líneas: no coincide con ningún `NOREG` de las líneas (642952 frente a 642953/642954).
- Contrapartida con `CANTIDAD` y `MONTO` positivos y producto con negativos en una **salida**; en una **entrada** los signos se invierten (producto +, contrapartida −).
- Suma de `MONTO` por `DUAL` = 0. Varios productos en un documento = varias parejas de líneas.
- La cuenta contrapartida depende del tipo de movimiento (Merma = `593109`); obtener la lista real con la consulta 4 de `consultas_examen.sql`.

### 4.2 Traslados – 3 líneas

Ejemplo del Excel: 2 NIU de `2080100000053` a `2080100000054`, PC = PV = 3.4 y PU = 4.5 (columna `CUENTAS.PU`; `CUENTAS.PV` vale 3.4).

| Campo | Línea 1 – origen | Línea 2 – destino | Línea 3 – diferencia |
|-------|------------------|-------------------|----------------------|
| NOREG | 642955 | 642956 | 642957 |
| DETALLE | `TRASLADO A <detalle destino>` | `TRASLADO DE <detalle origen>` | `Dif. por traslado de productos 2080100000053 a 2080100000054` |
| ULINK | origen | destino | destino |
| DUAL | **642955** | 642955 | 642955 |
| CANTIDAD | −2 | +2 | **NULL** |
| MONTO = SUBTOTAL | −6.8 | +6.8 | −(M1+M2) = 0 |
| PC = PV | 3.4 | 3.4 | 3.4 |
| PU = PU_OR | 4.5 (`CUENTAS.PU`) | 4.5 | 4.5 |
| IGV | 0.18 | 0.18 | NULL |
| UNIDAD | `NIU` | `NIU` | `''` |

Comunes: `TIPO_SESION = 30`, `TURNO = 0`, `CANCELADO = 0`, `RESTO = 0`, `ITEM = 0`, `ESPRODUCTO = 1`, `PRODUCTO` NULL, `CODIGO_VENDEDOR = ''`, `RESPONSABLE = ''`, `NUMOP = ''`, `NICK` = usuario; `CALCULO` y `TIPOOPERACION` quedan NULL.

Reglas:
- **`DUAL` = `NOREG` de la línea 1** (a diferencia de las salidas).
- Si cantidad y costo de origen y destino coinciden, la línea 3 vale 0; si difieren, vale la diferencia de valor para que el asiento sume 0.
- Origen ≠ destino, ambos con `ESPRODUCTO = 1`, y stock suficiente en el origen.

### 4.3 Diferencias entre los dos formatos (fuente típica de errores)

| Aspecto | Salidas / entradas | Traslados |
|---------|--------------------|-----------|
| Líneas | 2 por producto | 3 |
| `TIPO_SESION` | 3 | 30 |
| `DUAL` | `GEN_ID` aparte | `NOREG` de la línea 1 |
| `PRODUCTO` | código de barras | NULL |
| `RESTO`, `ITEM`, `ESPRODUCTO`, `IGV`, `PU`, `PU_OR`, `SUBTOTAL` | NULL | 0, 0, 1, 0.18, `CUENTAS.PU`, `CUENTAS.PU`, = MONTO |
| `CODIGO_VENDEDOR` | usuario | `''` |

### 4.4 Puntos confirmados (17-12-2026)

- **TURNO:** las pantallas de los requisitos b y c (`/movimientos`, `/traslados`) graban `TURNO = 0`, como los Excel. `turno = -1` de `config/inventario.php` queda solo para `/almacen/nuevo` y el ajuste de stock del proyecto base.
- **Contrapartida:** cada tipo del combo "Detalle Mov." tiene su cuenta en `config/inventario.php` (`movimientos`; Merma = `593109`). El ajuste de stock usa `3707`.
- **PRODUCTO en traslados:** el web graba NULL, igual que el legacy. `CODIGO_VENDEDOR`, `RESPONSABLE` y `NUMOP` quedan en `''`; el Excel no distingue `''` de NULL (`PRUEBAS.md` 5.1 y 5.2).
- **Stock negativo:** el legacy lo permite; el sistema web lo bloquea por configuración (`INVENTARIO_PERMITIR_STOCK_NEGATIVO`).
- **Stock desfasado:** en la base del cliente, `CUENTAS.CANTIDAD` de Mermas (`593109`) no coincide con `SUM(REGISTRO.CANTIDAD)` (consulta 5d). No lo causa el sistema web; ver `PRUEBAS.md` 5.3.

## 5. Cómo verificar (consultas de `database/sql/consultas_examen.sql`)

| Nº | Para qué |
|----|----------|
| 1 | Usuarios, roles y permisos de `FBUSERSV4` |
| 2 | Almacenes (hijos de `208`) y productos de un almacén |
| 3 | Buscador por términos separados por `;` (`CONTAINING`) |
| 4 | Cuentas contrapartida por tipo de movimiento (`TIPO_SESION = 3`, `ULINK` no empieza con `208`) |
| 5 | El asiento cuadra: `SUM(MONTO)` por `DUAL` = 0; coherencia de stock |
| 6 | Comparar línea por línea un `DUAL` del web con uno del legacy |

Las 23 consultas se ejecutaron sin errores el 17-12-2026 con isql (Firebird 3.0) sobre una copia de pruebas, reemplazando los parámetros por valores de ejemplo (almacén `20801`, producto `2080100000053`, DUAL de un traslado grabado desde el web).
