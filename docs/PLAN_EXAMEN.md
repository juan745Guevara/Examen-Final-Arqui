> **Nota:** plan de trabajo elaborado al inicio del examen. El proyecto Laravel quedó en la raíz del repositorio (no en `backend/`) y el reparto final de tareas está en el README.

# PLAN DEL EXAMEN – Market Campo Verde (Grupo A) · entrega 11:00 am

> **Estado al 17-12-2026:** los cuatro requisitos (a, b, c, d) están implementados y probados: 262 pruebas PHPUnit en verde y prueba en navegador 6 de 6. Lo que cambió respecto a este plan: en traslados `PRODUCTO` queda NULL (como el legacy, no `''`), y el buscador quedó en `/productos/buscar`. Estado detallado en `ARQUITECTURA.md` (secciones 6 y 9) y `PRUEBAS.md`.

## 0. Decisión de arquitectura (hacer primero, 10 min, la pide el examen)
**Recomendación: mantener el proyecto del profe (Laravel) pero en ARQUITECTURA POR CAPAS / MVC ligero**, justificándolo en `docs/ARQUITECTURA.md`:
- Capas: **Presentación** (Blade responsivo, celular/tablet) → **Controladores** → **Servicios de dominio** (`app/Services/Almacen/*`, `app/Services/Auth/*`) → **Acceso a datos** (PDO Firebird, SQL directo sobre CUENTAS/REGISTRO/FBUSERSV4).
- El login **NO usa bcrypt**: se crea un *UserProvider* propio que valida contra **FBUSERSV4** con el algoritmo `cifrado.pas` → la arquitectura por capas lo permite sin tocar la BD.
- Rendimiento en hosting barato: `php artisan optimize` (config/route/view cache), OPcache, sesiones en archivo, sin Vite/Node, sin colas, sin tabla `users`.
- Alternativa evaluada: PHP puro MVC (más liviano pero reescribir todo en 2h45 = riesgo); microservicios (excesivo para un market).

## 1. Hallazgos de los documentos (copiar como contexto a la IA)

### Requisito a – Login legacy + roles
- Tabla **FBUSERSV4**: `NICK` (PK, usuario), `CLAVE varchar(18)` (cifrada), `CATEGORIA varchar(24)` (rol: ADMIN / ALMACEN …), `PERMISOS`, `NOMBRE`, `APELLIDOPAT`, `APELLIDOMAT`, `DNI`, `TURNO`, `PUNTO_VENTA`.
- `cifrado.pas`: **sustitución carácter por carácter** (tabla fija). Validar: `encriptasimple2(clave_ingresada) === trim(CLAVE)`. Caracteres fuera de la tabla quedan igual.
- Roles: **ADMIN** → todo. **ALMACEN** → solo ajuste de stock, traslados y almacenes (entradas/salidas). Middleware `rol:ADMIN,ALMACEN`.
- Primero ver los datos: `SELECT NICK, CATEGORIA, PERMISOS, CLAVE FROM FBUSERSV4;`

### Requisito b – Entradas / Salidas (formSalidas.jpg + salidas.xlsx)
Formulario: Nº Doc, Fecha, Turno, **Detalle Mov.** (combo: Merma, …) + glosa, Producto (buscador), Cantidad, lista de ítems (Código, Movimiento, Cantidad, Producto, PU, Subtotal), Total, Registrar.
Registros generados (ejemplo Merma de 4 unid., costo 1.2):

| NOREG | DETALLE (máx 64 car.) | ULINK | DUAL | CANTIDAD | PC=PV | MONTO |
|---|---|---|---|---|---|---|
| 642953 | `Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 7401005914546;` | **593109** (cuenta del tipo de mov.) | 642952 | +4 | 1.2 | +4.8 |
| 642954 | `Stock Merma POR CONTEO EN PRODUCTOS Doc Nº123456; 4 NIU 74010059` | 2080100000005 (producto) | 642952 | −4 | 1.2 | −4.8 |

- **DUAL = un GEN_ID(GENNROREG,1) propio** pedido antes de las líneas (642952 no es ninguna línea); cada línea pide su NOREG.
- Formato DETALLE: `"<Tipo> <glosa> Doc Nº<doc>; <cant> <unidad> <codbarras>;"` y `"Stock " + lo mismo`, **cortado a 64 caracteres**.
- TIPO_SESION=3, TURNO=0, NICK y CODIGO_VENDEDOR = usuario, CALCULO=0, CANCELADO=0, RESPONSABLE='', NUMOP='', UNIDAD y PRODUCTO del producto. Suma MONTO = 0.
- Entrada = mismos registros con **signos invertidos** (producto +, contrapartida −).
- Cuentas de cada tipo de movimiento: consultar el legacy:
  ```sql
  SELECT r.ULINK, c.DETALLE, SUBSTRING(r.DETALLE FROM 1 FOR 25) AS MOV, COUNT(*)
    FROM REGISTRO r JOIN CUENTAS c ON c.LINK = r.ULINK
   WHERE r.TIPO_SESION = 3 AND r.ULINK NOT STARTING WITH '208'
   GROUP BY 1,2,3 ORDER BY 4 DESC;
  ```

### Requisito c – Traslados entre almacenes (formTraslados.jpg + traslados.xlsx)
Formulario: Almacén origen, Cuenta/Producto origen (buscador), Cantidad origen; Almacén destino, Cuenta/Producto destino, Cantidad destino; Fecha; Trasladar.

| NOREG | DETALLE | ULINK | DUAL | CANTIDAD | PC=PV | MONTO=SUBTOTAL | PU=PU_OR | IGV |
|---|---|---|---|---|---|---|---|---|
| 642955 | `TRASLADO A <detalle producto destino>` | origen 2080100000053 | **642955** | −2 | 3.4 | −6.8 | 4.5 | 0.18 |
| 642956 | `TRASLADO DE <detalle producto origen>` | destino 2080100000054 | 642955 | +2 | 3.4 | +6.8 | 4.5 | 0.18 |
| 642957 | `Dif. por traslado de productos <origen> a <destino>` | destino | 642955 | NULL | 3.4 | **0** (diferencia de valor) | 4.5 | NULL |

- **DUAL = NOREG de la primera línea**. TIPO_SESION=**30**, TURNO=0, CANCELADO=0, RESTO=0, ITEM=0, ESPRODUCTO=1, UNIDAD='NIU' (en la 3ª ''), PRODUCTO NULL, CODIGO_VENDEDOR=''.
- MONTO de la línea 3 = −(MONTO origen + MONTO destino) para que el asiento sume 0 (si cantidades/costos difieren).

### Buscador (Buscador.jpg) – común a b y c
- Combo **Almacén/Sucursal** (p. ej. `20801 Market Campo Verde`) → filtra `CUENTAS.ULINK = :almacen AND ESPRODUCTO = 1`.
- Texto con **términos separados por `;`** → todos deben cumplirse: `DETALLE CONTAINING 'ajinomen' AND DETALLE CONTAINING 'Gallina'` (también probar PRODUCTO = término).
- Columnas: Descripción, PU (PV), Stock (CANTIDAD), Unidad.
- Almacenes: `SELECT LINK, DETALLE FROM CUENTAS WHERE ULINK = '208' ORDER BY LINK;` (verificar en FlameRobin).

### Requisito d – Compatibilidad
Las pruebas comparan los registros generados por el web con salidas.xlsx / traslados.xlsx (mismos campos, signos, DUAL, TIPO_SESION, formato DETALLE, suma 0).

## 2. Reparto (cada uno su rama, commit por prompt)
| Rol | Quién | Tarea | Archivos |
|---|---|---|---|
| 1 BD | Miguel Andy | Consultas de FBUSERSV4 (roles reales), cuentas de tipos de movimiento, almacenes; `docs/ARQUITECTURA.md`; SQL en `database/sql/`; apoyo a todos | `database/`, `docs/` |
| 2 Front | Lourdes | Vistas Blade responsivas: Entradas/Salidas (como formSalidas), Traslados (como formTraslados), Buscador modal con almacén + `;`, menú según rol, login | `resources/views/`, `public/css/`, `prototipos/` |
| 3 Laravel | Juan | UserProvider legacy + cifrado + middleware de roles; servicios `RegistrarSalidaEntrada` y `RegistrarTraslado`; buscador; rutas | `app/`, `routes/`, `config/` |
| 4 Pruebas | Cristopher | Unit: cifrado (encripta/desencripta), formato DETALLE 64 car., líneas de salida/traslado = Excel, suma 0; Integration en STORE_PRUEBAS | `tests/`, `docs/PRUEBAS.md` |

Horario: 8:15 arquitectura + prompts · 8:30–10:00 desarrollo · 10:00–10:30 integración + pruebas · 10:30–10:50 README/capturas · **10:50 push final y enviar link al profe**.

## 3. Prompts listos
**Arquitectura (todos/BD, primero)**
```
Rol: Arquitecto de software.
Contexto: Sistema de inventarios Laravel 12 + Firebird 3.0 (STORE.FDB) para Market Campo Verde; se instalará en hosting barato donde Laravel es lento. El login debe usar la tabla legacy FBUSERSV4 con un cifrado propio (adjunto cifrado.pas), no bcrypt. Requisitos: login legacy con roles ADMIN/ALMACEN, entradas/salidas desde celular, traslados entre almacenes, registros compatibles con el sistema legacy (adjunto Excel).
Tarea: Evaluar MVC, MVP, por capas y microservicios y recomendar una; verificar si la arquitectura actual responde a los requisitos y qué optimizaciones aplicar.
Restricciones: 2 horas de desarrollo, 4 personas; no cambiar la base de datos.
Resultado: docs/ARQUITECTURA.md con diagrama de capas, comparación y decisión.
```

**Laravel – login legacy y roles**
```
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Tabla FBUSERSV4(NICK PK, CLAVE varchar(18) cifrada, CATEGORIA = rol, NOMBRE, APELLIDOPAT). Adjunto cifrado.pas (sustitución carácter por carácter).
Tarea: 1) Portar encriptasimple2/desencriptasimple2 a PHP (App\Support\CifradoLegacy). 2) Crear un UserProvider 'legacy' que busque por NICK y valide encriptasimple2(password) === trim(CLAVE); modelo UsuarioLegacy sobre FBUSERSV4 (PK NICK, sin timestamps, solo lectura). 3) Configurar config/auth.php para usarlo y dejar de usar la tabla users. 4) Middleware 'rol': ADMIN accede a todo, ALMACEN solo a ajuste de stock, traslados, entradas/salidas y almacenes.
Restricciones: No usar bcrypt ni modificar FBUSERSV4. Deja las demás tareas pendientes.
Resultado: Login con usuario y clave del sistema anterior y menú/rutas según rol.
```

**Laravel – entradas/salidas**
```
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Adjunto salidas.xlsx: registros que genera el sistema legacy para una Merma (2 líneas por producto).
Tarea: Servicio RegistrarSalidaEntrada que, en UNA transacción, por cada ítem inserte en REGISTRO exactamente con este formato: DUAL = GEN_ID(GENNROREG,1) pedido aparte antes de las líneas; línea 1 contrapartida en la cuenta del tipo de movimiento (Merma = 593109) con CANTIDAD +n y MONTO +n*PC; línea 2 en el producto con 'Stock ' + mismo detalle, CANTIDAD −n, MONTO −n*PC. DETALLE = "<Tipo> <glosa> Doc Nº<doc>; <n> <UNIDAD> <PRODUCTO>;" cortado a 64 caracteres. TIPO_SESION=3, TURNO=0, NICK y CODIGO_VENDEDOR = usuario, PC=PV=costo, CALCULO=0, CANCELADO=0. Entrada = signos invertidos. Varias líneas por documento.
Restricciones: suma de MONTO por DUAL = 0; rollback si falla; no tocar CUENTAS.CANTIDAD (lo hacen los triggers).
Resultado: Endpoint POST /movimientos y controlador listo para la vista.
```

**Laravel – traslados**
```
Rol: Programador experto en Laravel 12 y Firebird.
Contexto: Con el sistema en estudio. Adjunto traslados.xlsx con las 3 líneas que genera el legacy.
Tarea: Servicio RegistrarTraslado(origen, destino, cantOrigen, cantDestino, fecha) que inserte en una transacción: línea 1 origen "TRASLADO A <detalle destino>" CANTIDAD −cantOrigen MONTO −cantOrigen*PC; línea 2 destino "TRASLADO DE <detalle origen>" CANTIDAD +cantDestino MONTO +cantDestino*PC; línea 3 "Dif. por traslado de productos <linkOrigen> a <linkDestino>" en la cuenta destino, CANTIDAD NULL, MONTO = −(monto1+monto2). DUAL = NOREG de la línea 1. TIPO_SESION=30, TURNO=0, IGV=0.18, PU=PU_OR=PV, SUBTOTAL=MONTO, ESPRODUCTO=1, ITEM=0, RESTO=0, CANCELADO=0.
Restricciones: validar stock suficiente en origen; origen ≠ destino; suma MONTO = 0.
Resultado: Endpoint POST /traslados.
```

**Laravel – buscador**
```
Tarea: Endpoint GET /productos/buscar?almacen=20801&q=ajinomen;Gallina que divida q por ';' y exija que cada término esté en DETALLE (CONTAINING) o sea igual a PRODUCTO, filtrando CUENTAS.ULINK = almacen y ESPRODUCTO = 1; devuelve LINK, DETALLE, PV, CANTIDAD, UNIDAD, PC. Endpoint GET /almacenes con las cuentas hijas de 208.
```

**Frontend**
```
Rol: Desarrollador frontend experto en Blade, responsive (celular/tablet).
Contexto: Con el sistema en estudio. Adjunto formSalidas.jpg, formTraslados.jpg y Buscador.jpg del sistema legacy.
Tarea: Crear las vistas Entradas/Salidas, Traslados y un buscador modal (combo almacén + texto con términos separados por ';') reproduciendo los campos de las capturas, consumiendo /productos/buscar, /movimientos y /traslados. Menú según rol (ADMIN todo, ALMACEN solo almacén).
Restricciones: Blade + JS simple, sin React/Vue; mobile first.
Resultado: Pantallas usables desde celular.
```

**Pruebas**
```
Rol: Experto en PHPUnit con Laravel 12.
Contexto: Con el sistema en estudio; pruebas sobre STORE_PRUEBAS.FDB (tests/TestCase.php). Adjunto cifrado.pas, salidas.xlsx y traslados.xlsx.
Tarea: Unit: CifradoLegacy (ida y vuelta, ejemplos de la tabla), formato DETALLE cortado a 64, líneas de salida y traslado iguales al Excel (campos, signos, TIPO_SESION, DUAL), suma MONTO = 0. Feature: ALMACEN no entra a rutas de ADMIN. Integration: registrar salida y traslado y comparar con el Excel; rollback.
Resultado: php artisan test en verde y docs/PRUEBAS.md con la tabla de casos.
```
