# Diccionario de datos — STORE.FDB (sistema SisInventarios)

Base Firebird 3.0 (ODS 12), dialecto 3, charset WIN1252. Generado desde el DDL (`store_ddl.sql`) y `RDB$RELATION_FIELDS` (`diccionario.json`).

- **108 tablas**, 1220 columnas, 6 vistas, 28 procedimientos, 8 triggers, generadores: GENNROATENCION, GENNROREG.
- **No hay FOREIGN KEY declaradas**: las relaciones son lógicas (por convención de nombres), ver sección 2.
- Tablas nuevas del sistema web: `users`, `migrations` (Laravel) y la propuesta `INVENTARIO` (sección 5).

## 1. Tablas principales del caso (ajuste de inventario)

### CUENTAS
Plan de cuentas jerárquico que también guarda los productos (catálogo). Saldo (MONTO) y stock (CANTIDAD) los mantienen los triggers desde REGISTRO.  
PK: `NOREG` · Índices: `ULINK`, `DETALLE`, `LINK`, `PRODUCTO`, `CODIGOS`

| Campo | Tipo | Descripción |
|---|---|---|
| NOREG | INTEGER NOT NULL | PK. Número interno (PK usada por Eloquent). |
| FECHA | DATE | Fecha de creación. |
| DETALLE | VARCHAR(128) | Nombre de la cuenta / descripción del producto (búsqueda). |
| UNIDAD | VARCHAR(18) | Unidad de medida (código UN/ECE, p.ej. NIU, ZZ). |
| PRODUCTO | VARCHAR(18) | Código de barras / EAN / CUBSO del producto (puede repetirse en lotes). |
| CALCULO | SMALLINT |  |
| CANCELADO | INTEGER |  |
| RESTO | SMALLINT |  |
| TURNO | SMALLINT |  |
| TIPO_SESION | SMALLINT |  |
| NICK | VARCHAR(32) |  |
| CODIGO_VENDEDOR | VARCHAR(36) |  |
| RESPONSABLE | VARCHAR(128) |  |
| LINK | VARCHAR(32) | Código único de la cuenta (p.ej. 2080100000247). REGISTRO.ULINK apunta aquí. |
| ULINK | VARCHAR(32) | LINK de la cuenta padre (jerarquía). Productos de stock: 20801. |
| DUAL | INTEGER |  |
| FECHADETALLE | VARCHAR(75) |  |
| CANTIDAD | NUMERIC(16,6) | Stock actual = SUM(REGISTRO.CANTIDAD) (trigger RECALCULO_R_*). No editar a mano. |
| PC | NUMERIC(16,6) | Precio de costo (se usa para valorizar el ajuste). |
| PV | NUMERIC(16,6) | Precio de venta. |
| MONTO | NUMERIC(16,6) | Saldo = SUM(REGISTRO.MONTO) (trigger). |
| UNIDADPRODUCTO | VARCHAR(52) |  |
| PU | NUMERIC(16,6) | Precio unitario. |
| LIBROCONTABLE | VARCHAR(4) | Libro contable. |
| CUENTACONTABLE | VARCHAR(12) | Cuenta PCGE asociada. |
| ESPRODUCTO | SMALLINT DEFAULT 1 | 1 = producto, 0/NULL = cuenta contable. |
| MARCA | VARCHAR(128) | Marca. |
| TAMANIO | VARCHAR(16) |  |
| PCUSD | NUMERIC(9,6) |  |
| DESPLIEGUE | SMALLINT DEFAULT 0 |  |
| TIPOISC | SMALLINT |  |
| TASAISC | NUMERIC(12,6) |  |
| TIPODSCTO | SMALLINT |  |
| DSCTOUNIT | NUMERIC(12,6) |  |
| TIPOCARGO | SMALLINT |  |
| CARGOUNIT | NUMERIC(12,6) |  |
| TIPOOPERACION | SMALLINT | Afectación SUNAT por defecto. |
| PR | NUMERIC(12,6) |  |
| MINCOMPRA | NUMERIC(12,6) |  |
| FECHAVENCIMIENTO | DATE | Vencimiento (perecibles). |
| VERSION_IMG | VARCHAR(18) CHARACTER SET NONE |  |
| SERIE | VARCHAR(5) |  |
| CODIGOSUNAT | VARCHAR(10) | Código de producto SUNAT (UNSPSC/CUBSO). |
| AFECTOICBPER | SMALLINT |  |
| UBICACION | VARCHAR(64) | Ubicación en almacén. |
| PESO | NUMERIC(12,2) |  |
| STOCKMINIMO | NUMERIC(12,4) | Stock mínimo (alerta de stock bajo). |
| PMAYOR | NUMERIC(12,4) |  |
| ESTADOSERVPROD | SMALLINT DEFAULT 0 |  |
| FACTURABLE | SMALLINT DEFAULT 0 |  |
| PERECIBLE | SMALLINT DEFAULT 0 |  |
| CLASIFICADOR | VARCHAR(16) |  |
| NROLOTE | VARCHAR(32) | Número de lote. |
| PRESENTACION | VARCHAR(64) |  |
| RECETA | SMALLINT DEFAULT 0 |  |
| CODIGOS | VARCHAR(190) | Códigos alternos (búsqueda). |

### REGISTRO
Movimientos/asientos (partida doble). Cada operación tiene varias líneas unidas por DUAL; la suma de MONTO de una operación debe ser 0.  
PK: `NOREG` · Índices: `FECHA`, `ULINK`, `DUAL`, `CANCELADO`, `NUMOP`, `PRODUCTO`

| Campo | Tipo | Descripción |
|---|---|---|
| NOREG | INTEGER NOT NULL | PK. Número de movimiento, sale de GEN_ID(GENNROREG,1). Creciente, no consecutivo. |
| FECHA | DATE | Fecha del movimiento. |
| DETALLE | VARCHAR(250) | Glosa. Ajuste: "Sobrantes  5 NIU <cod>;" / "Stock Sobrantes  -5.00 NIU <cod>;". |
| UNIDAD | VARCHAR(18) | Unidad. |
| PRODUCTO | VARCHAR(18) | Código de barras del producto. |
| CALCULO | SMALLINT |  |
| CANCELADO | INTEGER |  |
| RESTO | SMALLINT |  |
| TURNO | SMALLINT | Turno (-1 en ajustes de almacén). |
| TIPO_SESION | SMALLINT | 0 Sistema, 1 Caja, 2 Venta (2x = punto de venta x), 3 Almacén, 4 Recepción, 5 Liquidación, 6 Bancos, 7 Exportación, 8 Cierre, 9 Descuentos, 10 Otros (COMMENT de la BD). |
| NICK | VARCHAR(32) | Usuario que registró. |
| CODIGO_VENDEDOR | VARCHAR(36) | Código del usuario/vendedor. |
| RESPONSABLE | VARCHAR(32) |  |
| ULINK | VARCHAR(32) | Cuenta/producto afectado (= CUENTAS.LINK). NUNCA nulo (lo usa el trigger). |
| DUAL | INTEGER | Agrupa las líneas de una operación = NOREG de la primera línea generada. |
| CANTIDAD | NUMERIC(16,6) | Variación de stock (+ entra, − sale). |
| PC | NUMERIC(16,6) | Costo unitario. |
| PV | NUMERIC(16,6) | Precio de venta. |
| MONTO | NUMERIC(16,6) | Importe con signo (debe/haber). Suma por DUAL = 0. |
| NUMOP | VARCHAR(16) | Número de documento (serie-número). |
| IGV | NUMERIC(16,6) | IGV. |
| PU | NUMERIC(16,6) | Precio unitario. |
| SUBTOTAL | NUMERIC(16,6) | Subtotal. |
| PUNTOVENTA | SMALLINT | Punto de venta. |
| VVUNIT | NUMERIC(16,6) |  |
| VVITEM | NUMERIC(16,6) |  |
| TIPOAFECTACION | SMALLINT | Catálogo 07 (afectación IGV). |
| ITEM | SMALLINT | Número de ítem en el comprobante. |
| TIPOOPERACION | SMALLINT | Afectación SUNAT (1001…); 0 en inventario. |
| PU_OR | NUMERIC(12,6) |  |
| ESPRODUCTO | SMALLINT |  |
| DNIATIENDE | VARCHAR(11) |  |
| DNIMEDICO | VARCHAR(11) |  |
| PAGOXORDENAR | NUMERIC(12,2) |  |
| PAGOXATENDER | NUMERIC(12,2) |  |
| RCPNUMOP | VARCHAR(16) |  |
| REFERENCIA | VARCHAR(255) |  |
| CODIGOSUNAT | VARCHAR(10) | Código SUNAT del producto. |
| MULTIPLO | SMALLINT |  |
| PESO | NUMERIC(12,2) |  |
| PMAYOR | NUMERIC(16,6) |  |
| FECHADETALLE | COMPUTED BY (FECHA//' '//DETALLE) | COMPUTED BY: FECHA||DETALLE (no se inserta). |
| UNIDADPRODUCTO | COMPUTED BY (UNIDAD//' '//PRODUCTO//'x'//CAST((cast(PV as decimal(10,4))) as VARCHAR(14))) | COMPUTED BY (no se inserta). |

### LOTEPRODUCTO
Lotes por producto (perecibles).  
PK: `NOREG` · Índices: `ULINK`

| Campo | Tipo | Descripción |
|---|---|---|
| NOREG | BIGINT NOT NULL |  |
| DUAL | BIGINT NOT NULL | Operación que originó el lote. |
| ULINK | VARCHAR(32) | Producto (CUENTAS.LINK). |
| CANTIDAD | NUMERIC(16,6) |  |
| STOCKACTUAL | NUMERIC(16,6) | Stock del lote. |
| FECHAVENCIMIENTO | DATE |  |
| OBSERVACIONES | VARCHAR(128) |  |
| NROLOTE | VARCHAR(24) |  |

### UNIDADESUNECE
Unidades de medida UN/ECE Rec. 20 (Catálogo 03 SUNAT): NIU, ZZ, KGM…  
PK: `UNIDAD` · Índices: —

| Campo | Tipo | Descripción |
|---|---|---|
| UNIDAD | VARCHAR(4) NOT NULL |  |
| DENOMINACION | VARCHAR(255) |  |
| UNIDADLOCAL | VARCHAR(8) |  |
| DENOMINACIONLOCAL | VARCHAR(255) |  |
| VISIBILIDAD | SMALLINT |  |

### CATALOGOSUNAT
Catálogo de productos SUNAT (UNSPSC: segmento/familia/clase/producto).  
PK: `CODIGO` · Índices: —

| Campo | Tipo | Descripción |
|---|---|---|
| CODIGO | BIGINT NOT NULL |  |
| SEGMENTO | VARCHAR(2) |  |
| FAMILIA | VARCHAR(2) |  |
| CLASE | VARCHAR(2) |  |
| PRODUCTO | VARCHAR(2) |  |
| NOMBRE | VARCHAR(128) |  |

### SESION
Sesiones de trabajo (turno, fecha, tipo de sesión, usuario).  
PK: `TURNO,FECHA,TIPO_SESION` · Índices: —

| Campo | Tipo | Descripción |
|---|---|---|
| TURNO | SMALLINT NOT NULL |  |
| FECHA | DATE NOT NULL |  |
| TIPO_SESION | SMALLINT NOT NULL |  |
| NICK | VARCHAR(32) NOT NULL |  |
| CODIGO_VENDEDOR | VARCHAR(36) NOT NULL |  |
| OBSERVACIONES | VARCHAR(124) |  |
| IDSESION | BIGINT |  |
| PUNTOVENTA | SMALLINT |  |

## 2. Relaciones lógicas
| Desde | Hacia | Significado |
|---|---|---|
| CUENTAS.ULINK | CUENTAS.LINK | cuenta padre (árbol del plan de cuentas) |
| REGISTRO.ULINK | CUENTAS.LINK | cuenta/producto que afecta el movimiento |
| REGISTRO.DUAL | REGISTRO.NOREG | línea "cabecera" de la operación |
| REGISTROVENTAS.DUAL / REGISTROCOMPRAS.DUAL | REGISTRO.DUAL | comprobante ↔ sus líneas |
| LOTEPRODUCTO.ULINK | CUENTAS.LINK | lotes del producto |
| INVENTARIO.DUAL (propuesta) | REGISTRO.DUAL | bitácora ↔ asiento del ajuste |

Cuentas usadas en el caso: **20801** (padre de productos en stock), **3707** (sobrantes y faltantes, contrapartida del ajuste), **5932** (utilidades, contrapartida de movimientos de almacén).

## 3. Lógica en la base (triggers, generadores)
| Objeto | Tabla | Momento | Qué hace |
|---|---|---|---|
| RECALCULO_R_INSERTAR | REGISTRO | AFTER INSERT | CUENTAS.MONTO y CANTIDAD = SUM de REGISTRO del ULINK |
| RECALCULO_R_ACTUALIZAR | REGISTRO | BEFORE UPDATE | ajusta MONTO/CANTIDAD (⚠ en el bloque CANTIDAD usa OLD/NEW.MONTO: bug) |
| RECALCULO_R_BORRADO | REGISTRO | BEFORE DELETE | resta el movimiento borrado |
| RECALCULO_C_* | CUENTAS | BEFORE INS/UPD/DEL | propagan MONTO a la cuenta padre |
| RV_NOBORRAR_ENVIADOS_SUNAT(_GUIA) | REGISTROVENTAS / GUIAREMISION | BEFORE DELETE | impide borrar comprobantes enviados a SUNAT |
| GENNROREG | — | — | numeración de NOREG (`SELECT GEN_ID(GENNROREG,1) FROM RDB$DATABASE`) |
| SP MAXNROREG | — | — | devuelve GEN_ID(GENNROREG,1) |
| SP ARRASTRE_STOCK(fechai,fechaf,producto) | — | — | stock inicial + variaciones por día (base para kardex) |
| SP MOVIMIENTOSPRODUCTO(fechai,fechaf,ulink) | — | — | movimientos de un producto (kardex) |
| VIEW VREGISTRO234R1 | — | — | movimientos con tipo/serie/número de comprobante (para Formato 12.1/13.1 – RS 234-2006) |

Procedimientos: ARRASTRE_STOCK, ARRASTRE_STOCK_FISICO, CADENADETALLES, CADENANUMOPS, CONSULTA_DOCUMENTO, CONSULTA_DOCUMENTO_VENCIDOS, DETALLECOMPRA, DETALLEITEM, FORMATO12_1, FORMATO13_1, INFORME_CLIENTE, INFORME_CLIENTE2, INFORME_CLIENTE3, INFORME_CLIENTE_DESDE, INFORME_CLIENTE_DESDE_2, INFORME_CLIENTE_PERIODOS, INFORME_UTILIDADES, LISTA_CREDITOS, LISTA_PRODUCTOS_VENCIDOS, MAXNROREG, MOVIMIENTOSPRODUCTO, NDETALLEVENTA, NDETALLEVENTACOT, NDETALLEVENTA_SD, RESUMENVENTAS, RESUMENVENTASPUNTO, RESUMENVENTASTODO, SUBDIARIO05  
Vistas: LINEACOMPROBANTE, LINEACOMPROBANTECOT, LINEACOMPROBANTE_SD, VNOMBREPERSONA, VREGISTRO, VREGISTRO234R1

## 4. Consultas útiles
```sql
-- Buscar producto por código de barras o descripción
SELECT NOREG, LINK, PRODUCTO, DETALLE, UNIDAD, CANTIDAD, PC FROM CUENTAS
 WHERE ULINK = '20801' AND ESPRODUCTO = 1 AND (PRODUCTO = :cod OR DETALLE CONTAINING :txt);
-- Stock calculado hasta un NOREG (control de concurrencia)
SELECT COALESCE(SUM(CANTIDAD),0) FROM REGISTRO WHERE ULINK = :link AND NOREG <= :noreg;
-- Verificar que un asiento cuadra
SELECT DUAL, SUM(MONTO) FROM REGISTRO WHERE DUAL = :dual GROUP BY DUAL;   -- debe dar 0
```

## 5. Tabla propuesta INVENTARIO (bitácora del ajuste)
```sql
CREATE SEQUENCE GEN_INVENTARIO_ID;
CREATE TABLE INVENTARIO (
  ID            BIGINT NOT NULL PRIMARY KEY,
  FECHA         DATE NOT NULL,
  HORA          TIME NOT NULL,
  USUARIO       VARCHAR(32) NOT NULL,      -- = users.username / REGISTRO.NICK
  TAREA         VARCHAR(64) NOT NULL,      -- 'AJUSTE STOCK', motivo
  ULINK         VARCHAR(32) NOT NULL,      -- producto (CUENTAS.LINK)
  PRODUCTO      VARCHAR(18),               -- código de barras
  STOCK_SISTEMA NUMERIC(16,6) NOT NULL,
  STOCK_REAL    NUMERIC(16,6) NOT NULL,
  DIFERENCIA    NUMERIC(16,6) NOT NULL,
  NOREG_CORTE   INTEGER,                   -- último NOREG considerado en el cálculo
  DUAL          INTEGER                    -- asiento generado en REGISTRO
);
```

## 6. Anexo: todas las tablas

<details><summary><b>ADJUNTO</b> — 30 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| AGRUPADO | SMALLINT |
| DOC | VARCHAR(11) |
| NOMBRE | VARCHAR(128) |
| TIPO | SMALLINT |
| NUMOP | VARCHAR(16) |
| FECHA1 | DATE |
| FECHA2 | DATE |
| DNI1 | VARCHAR(9) |
| DNI2 | VARCHAR(9) |
| NOMBRE1 | VARCHAR(128) |
| NOMBRE2 | VARCHAR(128) |
| TELEFONO1 | VARCHAR(18) |
| TELEFONO2 | VARCHAR(18) |
| DIRECCION1 | VARCHAR(128) |
| DIRECCION2 | VARCHAR(128) |
| PARENTESCO1 | VARCHAR(18) |
| PARENTESCO2 | VARCHAR(18) |
| PLACA1 | VARCHAR(12) |
| PLACA2 | VARCHAR(12) |
| DIAGNOSTICO1 | VARCHAR(128) |
| DIAGNOSTICO2 | VARCHAR(128) |
| DIAGNOSTICO3 | VARCHAR(128) |
| ESPECIALIDAD1 | VARCHAR(128) |
| ESPECIALIDAD2 | VARCHAR(128) |
| SERVICIO1 | VARCHAR(128) |
| SERVICIO2 | VARCHAR(128) |
| MONTO1 | NUMERIC(16,6) |
| MONTO2 | NUMERIC(16,6) |
| FIRMA | SMALLINT |

</details>

<details><summary><b>ADJUNTONRO</b> — 2 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| ADUAL | BIGINT NOT NULL |

</details>

<details><summary><b>ANTICIPOS</b> — 11 campos · PK ASIENTODESTINO,ASIENTOORIGEN </summary>

| Campo | Tipo |
|---|---|
| ASIENTODESTINO | BIGINT NOT NULL |
| ASIENTOORIGEN | BIGINT NOT NULL |
| SERIE | VARCHAR(5) |
| NUMERO | BIGINT |
| IMPORTETOTAL | NUMERIC(16,6) |
| TOTAL1001 | NUMERIC(16,6) |
| TOTAL1002 | NUMERIC(16,6) |
| TOTAL1003 | NUMERIC(16,6) |
| TOTAL1004 | NUMERIC(16,6) |
| TOTALIGV | NUMERIC(16,6) |
| TOTALISC | NUMERIC(16,6) |

</details>

<details><summary><b>ATENCIONES</b> — 36 campos · PK NROATENCION </summary>

| Campo | Tipo |
|---|---|
| NROATENCION | BIGINT NOT NULL |
| NROHISTORIA | BIGINT |
| DNI | VARCHAR(11) |
| DUAL | BIGINT |
| FECHA | DATE |
| TURNO | SMALLINT |
| HORA | TIME |
| IPRESS | SMALLINT |
| CAMA | VARCHAR(6) |
| EDAD | SMALLINT |
| FC | VARCHAR(6) |
| PA | VARCHAR(6) |
| FR | VARCHAR(6) |
| SATO2 | VARCHAR(6) |
| TEMP | VARCHAR(6) |
| PESO | VARCHAR(6) |
| TALLA | VARCHAR(6) |
| IMC | VARCHAR(6) |
| ESTABLECIMIENTOATENCION | VARCHAR(128) |
| ESTABLECIMIENTODESTINO | VARCHAR(128) |
| IDESPECIALIDAD | VARCHAR(4) |
| ESPECIALIDAD | VARCHAR(128) |
| FECHAINGRESO | DATE |
| CAJERO | VARCHAR(96) |
| ORDERNADOPOR | VARCHAR(96) |
| ATENDIDOPOR | VARCHAR(96) |
| NRODIAGINGRESO | BIGINT |
| NRODIAGEGRESO | BIGINT |
| NROTRATAMIENTO | BIGINT |
| NROEXAMENES | BIGINT |
| NRORESULTADOS | BIGINT |
| NRORECOMENDA | BIGINT |
| DNIMEDICO | VARCHAR(12) |
| DNIATIENDE | VARCHAR(12) |
| ATENDIDO | SMALLINT DEFAULT 0 |
| TRIAJE | SMALLINT DEFAULT 0 |

</details>

<details><summary><b>AUTOCARGO</b> — 9 campos · PK CODAUTOCARGO </summary>

| Campo | Tipo |
|---|---|
| CODAUTOCARGO | VARCHAR(18) NOT NULL |
| FRECUENCIAAPLICACION | VARCHAR(18) |
| DIAAPLICACION | SMALLINT |
| CODCUENTA | VARCHAR(18) |
| CODCUENTADESTINO | VARCHAR(18) |
| DETALLE | VARCHAR(64) |
| MONTO | NUMERIC(16,6) |
| ESTADO | VARCHAR(18) |
| ULTIMAAPLICACION | DATE |

</details>

<details><summary><b>BANCOS</b> — 5 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| CUENTA_BANCARIA | VARCHAR(45) |
| CODIGO_CUENTA | VARCHAR(32) |
| ARCHIVO_EXCEL | VARCHAR(32) |
| TIPOCUENTA | VARCHAR(24) |
| NUMEROCUENTA | VARCHAR(24) |

</details>

<details><summary><b>CANJES</b> — 8 campos · PK NROCANJE </summary>

| Campo | Tipo |
|---|---|
| NROCANJE | INTEGER NOT NULL |
| FECHA | DATE |
| HORA | TIME |
| ITEM | VARCHAR(250) |
| OBSERVACIONES | VARCHAR(250) |
| PUNTOS | NUMERIC(12,5) |
| USERID | VARCHAR(32) |
| DOC | VARCHAR(11) |

</details>

<details><summary><b>CANJESORTEO</b> — 6 campos · PK NROCANJE </summary>

| Campo | Tipo |
|---|---|
| NROCANJE | INTEGER NOT NULL |
| DNICLIENTE | VARCHAR(11) |
| DNIUSUARIO | VARCHAR(11) |
| FECHA | DATE |
| HORA | TIME |
| DETALLE | VARCHAR(128) |

</details>

<details><summary><b>CATALOGO14SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO15SUNAT</b> — 2 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |

</details>

<details><summary><b>CATALOGO17SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO52SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO53SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO54SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO55SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGO57SUNAT</b> — 5 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | VARCHAR(4) NOT NULL |
| VALOR | VARCHAR(128) |
| TASA | NUMERIC(12,4) |
| NIVEL | VARCHAR(64) |
| APLICA | VARCHAR(64) |

</details>

<details><summary><b>CATALOGOSUNAT</b> — 6 campos · PK CODIGO · Catálogo de productos SUNAT (UNSPSC: segmento/familia/clase/producto).</summary>

| Campo | Tipo |
|---|---|
| CODIGO | BIGINT NOT NULL |
| SEGMENTO | VARCHAR(2) |
| FAMILIA | VARCHAR(2) |
| CLASE | VARCHAR(2) |
| PRODUCTO | VARCHAR(2) |
| NOMBRE | VARCHAR(128) |

</details>

<details><summary><b>CATSUNATCLASE</b> — 2 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | INTEGER NOT NULL |
| NOMBRE | VARCHAR(128) |

</details>

<details><summary><b>CATSUNATFAMILIA</b> — 2 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | INTEGER NOT NULL |
| NOMBRE | VARCHAR(128) |

</details>

<details><summary><b>CATSUNATSEGMENTO</b> — 2 campos · PK CODIGO </summary>

| Campo | Tipo |
|---|---|
| CODIGO | INTEGER NOT NULL |
| NOMBRE | VARCHAR(128) |

</details>

<details><summary><b>CDR</b> — 19 campos · PK DUAL · Constancias de recepción SUNAT.</summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| FECHAENVIO | DATE |
| ID | VARCHAR(38) CHARACTER SET NONE DEFAULT 0 |
| ISSUEDATE | DATE |
| ISSUETIME | TIME |
| RESPONSEDATE | DATE |
| RESPONSETIME | TIME |
| NOTE | VARCHAR(255) |
| SENDERPARTY | VARCHAR(11) |
| RECEIVERPARTY | VARCHAR(11) |
| REFERENCEID | VARCHAR(23) |
| RESPONSECODE | INTEGER |
| DESCRIPTIONRESPONSE | VARCHAR(127) |
| DOCUMENTREFERENCE | VARCHAR(32) |
| PARTYIDENTIFICATION | VARCHAR(15) |
| FECHAEMISION | DATE |
| FECHAGENERACION | DATE |
| IMPORTECDR | NUMERIC(16,6) |
| REENVIADO | SMALLINT DEFAULT 0 |

</details>

<details><summary><b>CERTIFICADOS</b> — 6 campos · PK NOMBRE · Certificados digitales.</summary>

| Campo | Tipo |
|---|---|
| NOMBRE | VARCHAR(64) NOT NULL |
| CLAVE | VARCHAR(32) |
| VIGENCIAINICIO | DATE |
| VIGENCIAFIN | DATE |
| ARCHIVO | BLOB SUB_TYPE BINARY |
| ACTIVO | SMALLINT |

</details>

<details><summary><b>CIE10</b> — 3 campos · PK CIE10_X </summary>

| Campo | Tipo |
|---|---|
| CIE10_X | VARCHAR(6) NOT NULL |
| CIE10 | VARCHAR(6) |
| DESCRIPCION | VARCHAR(250) |

</details>

<details><summary><b>CITAMEDICO</b> — 14 campos · PK NROATENCION </summary>

| Campo | Tipo |
|---|---|
| NROATENCION | BIGINT NOT NULL |
| NROHISTORIA | BIGINT |
| DNIPACIENTE | VARCHAR(11) |
| DNIMEDICO | VARCHAR(11) |
| DNIATIENDE | VARCHAR(11) |
| IDESPECIALIDAD | VARCHAR(4) |
| ESPECIALIDAD | VARCHAR(128) |
| FECHA | DATE |
| HORA | TIME |
| DURACION | SMALLINT |
| SINTOMAS | VARCHAR(255) |
| ESTADOPAGO | SMALLINT |
| COSTO | NUMERIC(16,2) |
| ESTADOCITA | SMALLINT |

</details>

<details><summary><b>CLIENTE</b> — 9 campos · PK LINK · Clientes.</summary>

| Campo | Tipo |
|---|---|
| LINK | VARCHAR(18) NOT NULL |
| DNI | BIGINT |
| RUC | BIGINT |
| DIASCREDITO | SMALLINT |
| LIMITECREDITO | NUMERIC(16,6) |
| EMAIL | VARCHAR(64) |
| TELEFONO | VARCHAR(48) |
| CONTACTO | VARCHAR(64) |
| CLAVEWEB | VARCHAR(16) |

</details>

<details><summary><b>CLIENTEV2</b> — 22 campos · PK NRODOCUMENTO </summary>

| Campo | Tipo |
|---|---|
| NRODOCUMENTO | VARCHAR(12) NOT NULL |
| TIPODOCUMENTO | VARCHAR(2) |
| LINK | VARCHAR(36) |
| RAZONNOMBRE | VARCHAR(255) |
| DIASCREDITO | SMALLINT |
| LIMITECREDITO | NUMERIC(16,6) |
| EMAIL | VARCHAR(64) |
| TELEFONO | VARCHAR(48) |
| CONTACTO | VARCHAR(64) |
| CLAVEWEB | VARCHAR(16) |
| TIPOCLIENTE | VARCHAR(64) |
| TIPOORIGEN | SMALLINT |
| FECHANACIMIENTO | DATE |
| OCUPACION | VARCHAR(128) |
| DIRECCION | VARCHAR(250) |
| REFERENCIA | VARCHAR(250) |
| DNIFAMILIAR | VARCHAR(12) |
| TELEFONOCONTACTO | VARCHAR(16) |
| FECULTIMACOMPRA | DATE |
| DOCULTIMACOMPRA | VARCHAR(18) |
| PORCENTAJE_DESCUENTO | NUMERIC(16,2) |
| PORCENTAJE_MORA | NUMERIC(16,2) |

</details>

<details><summary><b>CONFIGURACION</b> — 3 campos · PK — · Configuración general del sistema.</summary>

| Campo | Tipo |
|---|---|
| PARAMETRO | VARCHAR(64) NOT NULL |
| VALOR | VARCHAR(128) |
| CATEGORIA | VARCHAR(32) DEFAULT '' |

</details>

<details><summary><b>CONFLOCAL</b> — 2 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| PC | VARCHAR(24) NOT NULL |
| LINEA | VARCHAR(128) |

</details>

<details><summary><b>CONFPERSONALIZADA</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ID | VARCHAR(32) |
| VALOR | VARCHAR(128) |
| INDICADOR | SMALLINT |

</details>

<details><summary><b>CONSTRUCTOR</b> — 18 campos · PK NOMBRE </summary>

| Campo | Tipo |
|---|---|
| NOMBRE | VARCHAR(36) NOT NULL |
| CAPACIDAD | DOUBLE PRECISION |
| PRODUCTO | VARCHAR(18) |
| FORMA | VARCHAR(24) |
| ALTO | DOUBLE PRECISION |
| ANCHO | DOUBLE PRECISION |
| LARGO | DOUBLE PRECISION |
| FACTOR | DOUBLE PRECISION |
| METODO | VARCHAR(24) |
| X | SMALLINT |
| Y | SMALLINT |
| H | SMALLINT |
| W | SMALLINT |
| RA | SMALLINT |
| RB | SMALLINT |
| MEDIDA | SMALLINT |
| GALONES | DOUBLE PRECISION |
| UNIDAD | VARCHAR(12) |

</details>

<details><summary><b>CONTEO</b> — 10 campos · PK — · Conteo de caja por sesión (dólares, soles) – NO es conteo de inventario.</summary>

| Campo | Tipo |
|---|---|
| TURNO | SMALLINT NOT NULL |
| FECHA | DATE NOT NULL |
| TIPO_SESION | SMALLINT NOT NULL |
| NICK | VARCHAR(32) NOT NULL |
| CODIGO_VENDEDOR | VARCHAR(36) NOT NULL |
| DETALLE | VARCHAR(45) NOT NULL |
| DOLAR | NUMERIC(16,6) |
| CAMBIO | NUMERIC(16,6) |
| SOLES | NUMERIC(16,6) |
| CUENTACAJA | VARCHAR(32) |

</details>

<details><summary><b>CONTRATOCREDITO</b> — 20 campos · PK ASIENTO </summary>

| Campo | Tipo |
|---|---|
| ASIENTO | BIGINT NOT NULL |
| FECHAFIRMA | DATE |
| FIRMANTE | VARCHAR(254) |
| DOCFIRMANTE | VARCHAR(12) |
| DOMFIRMANTE | VARCHAR(254) |
| ESTADOCIVIL | VARCHAR(16) |
| CONYUGE | VARCHAR(254) |
| DOCCONYUGE | VARCHAR(12) |
| DOMCONYUGE | VARCHAR(254) |
| LIMITECREDITO | NUMERIC(12,2) |
| CUOTAS | SMALLINT |
| IMPORTECUOTA | NUMERIC(12,2) |
| FINALIDAD | VARCHAR(254) |
| DESTINO | VARCHAR(254) |
| MONEDA | VARCHAR(12) |
| PERIODOGRACIA | SMALLINT |
| SEGURODESGRAVAMEN | VARCHAR(32) |
| GASTOSJUDICIALES | VARCHAR(127) |
| PRODUCTO | VARCHAR(127) |
| INTERESMORATORIO | VARCHAR(16) |

</details>

<details><summary><b>CONTRATOEMPLEADO</b> — 14 campos · PK CODCONTRATO </summary>

| Campo | Tipo |
|---|---|
| CODCONTRATO | INTEGER NOT NULL |
| INICIOCONTRATO | DATE |
| FINCONTRATO | DATE |
| DNI | VARCHAR(10) |
| AREA | VARCHAR(128) |
| CARGO | VARCHAR(128) |
| PROFESION | VARCHAR(128) |
| REGCPROF | VARCHAR(12) |
| ESPECIALIDAD | VARCHAR(128) |
| REGESPEC | VARCHAR(12) |
| INGRESOS | NUMERIC(12,6) |
| DESCUENTOS | NUMERIC(12,6) |
| APORTES | NUMERIC(12,6) |
| ESTADO | SMALLINT |

</details>

<details><summary><b>CONVENIOPACIENTE</b> — 8 campos · PK FECHA,DNIPACIENTE </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE NOT NULL |
| DNIPACIENTE | INTEGER NOT NULL |
| DNITITULAR | VARCHAR(8) |
| NOMBRETITULAR | VARCHAR(128) |
| PARENTESCO | VARCHAR(64) |
| RUCCONTRATANTE | VARCHAR(11) |
| RAZONCONTRATANTE | VARCHAR(128) |
| NROCARNET | VARCHAR(16) |

</details>

<details><summary><b>COTIZACION</b> — 17 campos · PK NRO </summary>

| Campo | Tipo |
|---|---|
| NRO | INTEGER NOT NULL |
| FECHA | VARCHAR(12) |
| TURNO | SMALLINT |
| SERIE | VARCHAR(4) |
| NUMERO | INTEGER |
| DOCDNI | VARCHAR(11) |
| NOMBRE | VARCHAR(250) |
| DIRECCION | VARCHAR(250) |
| TELEFONO | VARCHAR(16) |
| TOTAL | NUMERIC(16,2) |
| GARANTIA | VARCHAR(64) |
| PLAZOENTREGA | VARCHAR(64) |
| PLAZOREPOSICION | VARCHAR(64) |
| LUGARENTREGA | VARCHAR(64) |
| EMAILCLIENTE | VARCHAR(64) |
| FECHAVENCIMIENTO | VARCHAR(12) |
| OBSERVACIONES | VARCHAR(250) |

</details>

<details><summary><b>CRMEMPRESA</b> — 10 campos · PK IDCRM </summary>

| Campo | Tipo |
|---|---|
| IDCRM | INTEGER NOT NULL |
| ESTADOCRM | SMALLINT |
| NOMBRE | VARCHAR(255) |
| DESCRIPCION | VARCHAR(255) |
| FECHAINICIO | DATE |
| HORAINICIO | TIME |
| FECHAFIN | DATE |
| HORAFIN | TIME |
| COSTOTOTAL | NUMERIC(16,4) |
| COSTOPARCIAL | NUMERIC(16,4) |

</details>

<details><summary><b>CRONOGRAMACREDITOS</b> — 6 campos · PK DUAL,NRO </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| NRO | INTEGER NOT NULL |
| FECHA | DATE |
| MONTO | NUMERIC(16,4) |
| OBSERVACION | VARCHAR(64) |
| DATA | VARCHAR(64) |

</details>

<details><summary><b>CUENTAS</b> — 56 campos · PK NOREG · Plan de cuentas jerárquico que también guarda los productos (catálogo). Saldo (MONTO) y stock (CANTIDAD) los mantienen los triggers desde REGISTRO.</summary>

| Campo | Tipo |
|---|---|
| NOREG | INTEGER NOT NULL |
| FECHA | DATE |
| DETALLE | VARCHAR(128) |
| UNIDAD | VARCHAR(18) |
| PRODUCTO | VARCHAR(18) |
| CALCULO | SMALLINT |
| CANCELADO | INTEGER |
| RESTO | SMALLINT |
| TURNO | SMALLINT |
| TIPO_SESION | SMALLINT |
| NICK | VARCHAR(32) |
| CODIGO_VENDEDOR | VARCHAR(36) |
| RESPONSABLE | VARCHAR(128) |
| LINK | VARCHAR(32) |
| ULINK | VARCHAR(32) |
| DUAL | INTEGER |
| FECHADETALLE | VARCHAR(75) |
| CANTIDAD | NUMERIC(16,6) |
| PC | NUMERIC(16,6) |
| PV | NUMERIC(16,6) |
| MONTO | NUMERIC(16,6) |
| UNIDADPRODUCTO | VARCHAR(52) |
| PU | NUMERIC(16,6) |
| LIBROCONTABLE | VARCHAR(4) |
| CUENTACONTABLE | VARCHAR(12) |
| ESPRODUCTO | SMALLINT DEFAULT 1 |
| MARCA | VARCHAR(128) |
| TAMANIO | VARCHAR(16) |
| PCUSD | NUMERIC(9,6) |
| DESPLIEGUE | SMALLINT DEFAULT 0 |
| TIPOISC | SMALLINT |
| TASAISC | NUMERIC(12,6) |
| TIPODSCTO | SMALLINT |
| DSCTOUNIT | NUMERIC(12,6) |
| TIPOCARGO | SMALLINT |
| CARGOUNIT | NUMERIC(12,6) |
| TIPOOPERACION | SMALLINT |
| PR | NUMERIC(12,6) |
| MINCOMPRA | NUMERIC(12,6) |
| FECHAVENCIMIENTO | DATE |
| VERSION_IMG | VARCHAR(18) CHARACTER SET NONE |
| SERIE | VARCHAR(5) |
| CODIGOSUNAT | VARCHAR(10) |
| AFECTOICBPER | SMALLINT |
| UBICACION | VARCHAR(64) |
| PESO | NUMERIC(12,2) |
| STOCKMINIMO | NUMERIC(12,4) |
| PMAYOR | NUMERIC(12,4) |
| ESTADOSERVPROD | SMALLINT DEFAULT 0 |
| FACTURABLE | SMALLINT DEFAULT 0 |
| PERECIBLE | SMALLINT DEFAULT 0 |
| CLASIFICADOR | VARCHAR(16) |
| NROLOTE | VARCHAR(32) |
| PRESENTACION | VARCHAR(64) |
| RECETA | SMALLINT DEFAULT 0 |
| CODIGOS | VARCHAR(190) |

</details>

<details><summary><b>CUOTASCREDITO</b> — 4 campos · PK ASIENTODESTINO,NROCUOTA </summary>

| Campo | Tipo |
|---|---|
| ASIENTODESTINO | BIGINT NOT NULL |
| NROCUOTA | SMALLINT NOT NULL |
| FECHAPAGO | DATE |
| IMPORTEPAGO | NUMERIC(16,6) |

</details>

<details><summary><b>DATOSATENCION</b> — 6 campos · PK NRODATO </summary>

| Campo | Tipo |
|---|---|
| NRODATO | BIGINT NOT NULL |
| ITEM | SMALLINT |
| CANTIDAD | SMALLINT |
| DESCCRIPCION | VARCHAR(255) |
| ULINK | VARCHAR(32) |
| HORARIO | VARCHAR(255) |

</details>

<details><summary><b>DATOSEMPLEADO</b> — 7 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| CODCONTRATO | INTEGER NOT NULL |
| DNI | VARCHAR(10) |
| TIPODATO | VARCHAR(2) |
| PERIODO | VARCHAR(12) |
| CODIGO | VARCHAR(6) |
| CONCEPTO | VARCHAR(128) |
| IMPORTE | NUMERIC(12,6) |

</details>

<details><summary><b>DATOSPROFORMA</b> — 19 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| GARANTIA | VARCHAR(64) |
| PLAZOENTREGA | VARCHAR(64) |
| PLAZOREPOSICION | VARCHAR(64) |
| LUGARENTREGA | VARCHAR(64) |
| OBSERVACIONES | VARCHAR(128) |
| TELEFONO | VARCHAR(16) |
| CELULAR | VARCHAR(16) |
| FAX | VARCHAR(16) |
| EMAILCLIENTE | VARCHAR(64) |
| CONTACTO | VARCHAR(128) |
| ASESORCOMERCIAL | VARCHAR(128) |
| TELEFONOASESOR | VARCHAR(16) |
| EMAILASESOR | VARCHAR(64) |
| OBS1 | VARCHAR(255) |
| OBS2 | VARCHAR(255) |
| OBS3 | VARCHAR(255) |
| OBS4 | VARCHAR(255) |
| OBS5 | VARCHAR(255) |

</details>

<details><summary><b>DATOSSORTEO</b> — 4 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| NROSORTEO | INTEGER NOT NULL |
| TIPODATO | SMALLINT NOT NULL |
| NRODATO | SMALLINT NOT NULL |
| DETALLE | VARCHAR(127) |

</details>

<details><summary><b>DATOSTABLA</b> — 5 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ID | INTEGER |
| CATEGORIA | VARCHAR(4) |
| DESCRIPCION | VARCHAR(255) |
| GRUPO | VARCHAR(4) |
| DOC | VARCHAR(12) |

</details>

<details><summary><b>DESCUENTOS_CLIENTES</b> — 5 campos · PK NRODOCUMENTO,LINKPRODUCTO </summary>

| Campo | Tipo |
|---|---|
| NRODOCUMENTO | VARCHAR(18) NOT NULL |
| LINKPRODUCTO | VARCHAR(32) NOT NULL |
| PRODUCTO | VARCHAR(32) NOT NULL |
| DETALLE | VARCHAR(254) NOT NULL |
| DESCUENTO | NUMERIC(16,4) |

</details>

<details><summary><b>DESPACHO</b> — 5 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| FECHA | DATE |
| HORA | TIME |
| USUARIO | VARCHAR(32) |
| OBSERVACIONES | VARCHAR(255) |

</details>

<details><summary><b>DESTBANCOS</b> — 6 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| CODIGO_CUENTA | VARCHAR(32) |
| CUENTA_DESTINO | VARCHAR(20) |
| BUSCAR1 | VARCHAR(20) |
| OPERADOR | SMALLINT |
| BUSCAR2 | VARCHAR(20) |
| TIPODESTINO | SMALLINT |

</details>

<details><summary><b>DETALLECOTIZACION</b> — 8 campos · PK NRO,ORDEN </summary>

| Campo | Tipo |
|---|---|
| NRO | INTEGER NOT NULL |
| ORDEN | SMALLINT NOT NULL |
| CODIGO | VARCHAR(32) |
| CANTIDAD | NUMERIC(16,2) |
| DESCRIPCION | VARCHAR(250) |
| PU | NUMERIC(16,2) |
| SUBTOTAL | NUMERIC(16,2) |
| ALMACEN | VARCHAR(12) |

</details>

<details><summary><b>DETALLESLIQ</b> — 4 campos · PK IDLIQ,LINK </summary>

| Campo | Tipo |
|---|---|
| IDLIQ | VARCHAR(32) NOT NULL |
| LINK | VARCHAR(32) NOT NULL |
| DETALLE | VARCHAR(45) |
| FLAGLIQ | SMALLINT |

</details>

<details><summary><b>DETCONVENIO</b> — 14 campos · PK DUAL,ID </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| ID | SMALLINT NOT NULL |
| CANTIDAD | NUMERIC(16,6) |
| UNIDAD | VARCHAR(18) |
| DESCRIPCION | VARCHAR(128) |
| PU | NUMERIC(16,6) |
| SUBTOTAL | NUMERIC(16,6) |
| ULINK | VARCHAR(32) |
| COMPROBANTE | VARCHAR(14) |
| COBERTURA | NUMERIC(16,6) |
| DETALLECONVENIO | VARCHAR(128) |
| SUBTOTAL_BO | NUMERIC(16,6) |
| PU_BO | NUMERIC(16,6) |
| COPAGOFIJO | SMALLINT DEFAULT 0 |

</details>

<details><summary><b>DETCONVENIOPACIENTE</b> — 12 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| DNIPACIENTE | VARCHAR(8) |
| NOMBREPACIENTE | VARCHAR(128) |
| PARENTESCO | VARCHAR(64) |
| DNITITULAR | VARCHAR(8) |
| NOMBRETITULAR | VARCHAR(128) |
| CONVENIO | VARCHAR(128) |
| RUCCONTRATANTE | VARCHAR(12) |
| RAZONCONTRATANTE | VARCHAR(128) |
| NROCARNET | VARCHAR(16) |
| NROLIQUIDACION | INTEGER |
| ANYO | INTEGER |

</details>

<details><summary><b>DETRACCION</b> — 14 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | INTEGER NOT NULL |
| TIPODETRACCION | VARCHAR(4) |
| MEDIOPAGO | VARCHAR(4) |
| CUENTAPAGO | VARCHAR(24) |
| PORCENTAJEDETRACCION | NUMERIC(12,4) |
| TOTALDETRACCION | NUMERIC(12,4) |
| UBIGEOORIGEN | VARCHAR(8) |
| DIRECCIONORIGEN | VARCHAR(240) |
| UBIGEODESTINO | VARCHAR(8) |
| DIRECCIONDESTINO | VARCHAR(240) |
| VRSERVICIOTRANSPORTE | NUMERIC(12,4) |
| VRCARGAEFECTIVA | NUMERIC(12,4) |
| VRCARGAUTIL | NUMERIC(12,4) |
| DETALLEVIAJE | VARCHAR(240) |

</details>

<details><summary><b>DETSERVICIO</b> — 10 campos · PK NROSERVICIO,ITEM </summary>

| Campo | Tipo |
|---|---|
| NROSERVICIO | INTEGER NOT NULL |
| ITEM | SMALLINT NOT NULL |
| ULINK | VARCHAR(18) |
| FECHA | DATE |
| CANTIDAD | NUMERIC(12,2) |
| DETALLE | VARCHAR(255) |
| UNIDAD | VARCHAR(4) |
| PRECIO | NUMERIC(12,2) |
| SUBTOTAL | NUMERIC(12,2) |
| CLASIFICACION | SMALLINT |

</details>

<details><summary><b>DIAGNOSTICOS</b> — 4 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(10) |
| FECHA | DATE |
| ESPECIALIDAD | VARCHAR(128) |
| DIAGNOSTICO | VARCHAR(2048) |

</details>

<details><summary><b>ESTADO</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| MENSAJE | VARCHAR(255) |
| EXCLUSIVO | VARCHAR(32) |
| EXPULSADO | VARCHAR(32) |

</details>

<details><summary><b>FAMILIAR</b> — 3 campos · PK DNI,DNIFAMILIAR </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(12) NOT NULL |
| DNIFAMILIAR | VARCHAR(12) NOT NULL |
| PARENTESCO | VARCHAR(64) |

</details>

<details><summary><b>FBUSERSV4</b> — 18 campos · PK NICK </summary>

| Campo | Tipo |
|---|---|
| NICK | VARCHAR(32) NOT NULL |
| CATEGORIA | VARCHAR(24) |
| CLAVE | VARCHAR(18) |
| NOMBRE | VARCHAR(32) |
| APELLIDOPAT | VARCHAR(32) |
| APELLIDOMAT | VARCHAR(32) |
| VERCOSTE | SMALLINT |
| PERMISOS | VARCHAR(32) |
| TEMA | SMALLINT DEFAULT 1 |
| SERIE_BOLETA | VARCHAR(4) |
| SERIE_FACTURA | VARCHAR(4) |
| SERIE_NOTACREDITO | VARCHAR(4) |
| SERIE_NOTADEBITO | VARCHAR(4) |
| PUNTO_VENTA | VARCHAR(16) |
| DNI | VARCHAR(8) |
| CUENTACAJA | VARCHAR(32) |
| TURNO | SMALLINT |
| SERIE_NOTAPEDIDO | VARCHAR(4) |

</details>

<details><summary><b>GUIAREMISION</b> — 40 campos · PK DUAL · Guías de remisión electrónicas.</summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| SERIEDOC | VARCHAR(8) |
| NUMERODOC | INTEGER |
| FECHAEMISION | DATE |
| FECHATRASLADO | DATE |
| PUNTOPARTIDA | VARCHAR(255) |
| PUNTOLLEGADA | VARCHAR(255) |
| RAZONSOCIALDESTINATARIO | VARCHAR(255) |
| RUC | VARCHAR(20) CHARACTER SET NONE |
| PLACA | VARCHAR(128) |
| MARCA | VARCHAR(64) |
| CERTINSCRIPCION | VARCHAR(32) |
| LICENCIACONDUCIR | VARCHAR(16) |
| RAZONSOCIALTRANSPORTE | VARCHAR(255) |
| TIPODOCPAGO | VARCHAR(16) |
| NROCOMPROBANTEPAGO | VARCHAR(16) |
| MOTIVOTRASLADO | VARCHAR(128) |
| RUCTRANSPORTE | VARCHAR(12) |
| TIPOGUIA | SMALLINT |
| PESOTOTAL | NUMERIC(12,2) |
| DOCREFERENCIA | VARCHAR(255) |
| ENVIOSUNAT | SMALLINT DEFAULT 0 |
| FECHAENVIO | DATE |
| TIPODOCREFERENCIA | VARCHAR(2) |
| CONREFERENCIA | SMALLINT |
| CODIGOTRASLADO | VARCHAR(2) |
| TRASBORDOPROGRAMADO | VARCHAR(2) |
| UNIDADPESO | VARCHAR(4) DEFAULT 'KGM' |
| TOTALPAQUETES | INTEGER DEFAULT 1 |
| TRANSPORTMODECODE | VARCHAR(2) |
| DNIS | VARCHAR(64) |
| UBIGEOORIGEN | VARCHAR(8) |
| UBIGEODESTINO | VARCHAR(8) |
| CONTENEDOR | VARCHAR(8) |
| AEREOPUERTO | VARCHAR(8) |
| NOTE | VARCHAR(128) |
| NROPEDIDO | VARCHAR(64) |
| ORDENCOMPRA | VARCHAR(64) |
| SCOP | VARCHAR(64) |
| CODIGOPAGO | VARCHAR(64) |

</details>

<details><summary><b>HASHCODES</b> — 3 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| CODE | VARCHAR(255) |
| UPDT | SMALLINT DEFAULT 0 |

</details>

<details><summary><b>HISTORIACLINICA</b> — 49 campos · PK NROHISTORIA </summary>

| Campo | Tipo |
|---|---|
| NROHISTORIA | BIGINT NOT NULL |
| DNI | VARCHAR(10) |
| TIPODOC | VARCHAR(16) |
| NOMBRE | VARCHAR(32) |
| APELLIDOPATERNO | VARCHAR(32) |
| APELLIDOMATERNO | VARCHAR(32) |
| SEXO | VARCHAR(12) |
| ESTADOCIVIL | VARCHAR(12) |
| GRADOINSTRUCCION | VARCHAR(32) |
| ASEGURADO | VARCHAR(3) |
| NROCARNET | VARCHAR(12) |
| FECHANACIMIENTO | DATE |
| LNLUGAR | VARCHAR(32) |
| NACIONALIDAD | VARCHAR(32) |
| LNDEPARTAMENTO | VARCHAR(32) |
| LNPROVINCIA | VARCHAR(32) |
| LNDISTRITO | VARCHAR(32) |
| DMCIUDAD | VARCHAR(32) |
| DIRECCION | VARCHAR(64) |
| TELEFONO | VARCHAR(32) |
| EMAIL | VARCHAR(32) |
| DMDEPARTAMENTO | VARCHAR(32) |
| DMPROVINCIA | VARCHAR(32) |
| DMDISTRITO | VARCHAR(32) |
| FOTO | VARCHAR(16) |
| DFPADRE | VARCHAR(64) |
| DFMADRE | VARCHAR(64) |
| DFVIVEP | VARCHAR(2) |
| DFVIVEM | VARCHAR(2) |
| DFDOMICILIO | VARCHAR(64) |
| DTOCUPACION | VARCHAR(64) |
| DTTRABAJO | VARCHAR(64) |
| DTDOMICILIO | VARCHAR(64) |
| DTTELEFONO | VARCHAR(16) |
| ECNOMBRE | VARCHAR(64) |
| ECDOMICILIO | VARCHAR(64) |
| ECTELEFONO | VARCHAR(16) |
| RPNOMBRE | VARCHAR(64) |
| RPRELACION | VARCHAR(24) |
| RPDOMICILIO | VARCHAR(64) |
| RPTELEFONO | VARCHAR(16) |
| ULTIMATENCION | VARCHAR(12) CHARACTER SET NONE |
| CONSULTORIO | VARCHAR(64) |
| FECHAFALLECIMIENTO | VARCHAR(12) CHARACTER SET NONE |
| FECHAINGRESO | DATE |
| FECHACREACION | DATE |
| NICK | VARCHAR(32) |
| ESPECIALIDAD | VARCHAR(128) |
| DIAGNOSTICO | VARCHAR(2048) |

</details>

<details><summary><b>HORARIOCITAMEDICO</b> — 7 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(11) |
| DIA | SMALLINT |
| ESPECIALIDAD | VARCHAR(128) |
| HORAINICIO | TIME |
| HORAFIN | TIME |
| DURACIONPROMEDIO | SMALLINT |
| ESTADO | SMALLINT |

</details>

<details><summary><b>INCIDENCIAS</b> — 10 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE |
| HORA | TIME |
| USUARIO | VARCHAR(32) |
| TIPO_SESION | SMALLINT |
| ACCION | VARCHAR(64) |
| MOTIVO | VARCHAR(128) |
| DATOS | VARCHAR(128) |
| COMPROBANTE | VARCHAR(32) |
| DOCUMENTO | VARCHAR(32) |
| ASIENTO | BIGINT |

</details>

<details><summary><b>INTERESESCOMISION</b> — 6 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| LINK | VARCHAR(32) |
| NRO | INTEGER |
| TIPOINTERES | SMALLINT |
| INTERES | NUMERIC(12,2) |
| COMISION | NUMERIC(12,2) |
| RUCDNI | VARCHAR(12) |

</details>

<details><summary><b>ISLA</b> — 5 campos · PK NOISLA,MAQUINA </summary>

| Campo | Tipo |
|---|---|
| NOISLA | SMALLINT NOT NULL |
| MAQUINA | SMALLINT NOT NULL |
| PRODUCTO | VARCHAR(18) |
| INACTIVO | SMALLINT |
| TRABAJO | SMALLINT |

</details>

<details><summary><b>ITEMPROPIEDADES</b> — 5 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ASIENTO | BIGINT NOT NULL |
| NUMERO | SMALLINT |
| PARAMETRO | VARCHAR(250) |
| VALOR | VARCHAR(250) |
| ORDEN | SMALLINT |

</details>

<details><summary><b>LIQUIDACION</b> — 3 campos · PK IDLIQ </summary>

| Campo | Tipo |
|---|---|
| IDLIQ | VARCHAR(32) NOT NULL |
| NOMBRELIQ | VARCHAR(64) |
| ICONO | SMALLINT |

</details>

<details><summary><b>LOTEPRODUCTO</b> — 8 campos · PK NOREG · Lotes por producto (perecibles).</summary>

| Campo | Tipo |
|---|---|
| NOREG | BIGINT NOT NULL |
| DUAL | BIGINT NOT NULL |
| ULINK | VARCHAR(32) |
| CANTIDAD | NUMERIC(16,6) |
| STOCKACTUAL | NUMERIC(16,6) |
| FECHAVENCIMIENTO | DATE |
| OBSERVACIONES | VARCHAR(128) |
| NROLOTE | VARCHAR(24) |

</details>

<details><summary><b>MENSAJES</b> — 6 campos · PK ID </summary>

| Campo | Tipo |
|---|---|
| ID | INTEGER NOT NULL |
| MENSAJE | VARCHAR(255) |
| PRIORIDAD | SMALLINT |
| USUARIOS | VARCHAR(255) |
| ACCION | VARCHAR(128) |
| ACTIVO | SMALLINT |

</details>

<details><summary><b>MOVCONSTRUCTOR</b> — 10 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| NOMBRE | VARCHAR(36) NOT NULL |
| FECHA | DATE NOT NULL |
| TURNO | SMALLINT |
| TIPO_SESION | SMALLINT |
| NICK | VARCHAR(32) |
| CODIGO_VENDEDOR | VARCHAR(36) |
| PRODUCTO | VARCHAR(18) |
| MEDIDA | SMALLINT |
| GALONES_MED | DOUBLE PRECISION |
| GALONES_LOG | DOUBLE PRECISION |

</details>

<details><summary><b>MOVCRMEMPRESA</b> — 10 campos · PK IDCRM,NROMOV </summary>

| Campo | Tipo |
|---|---|
| IDCRM | INTEGER NOT NULL |
| NROMOV | INTEGER NOT NULL |
| ESTADOCRM | SMALLINT |
| FECHA | DATE |
| HORA | TIME |
| TIPOOPERACION | SMALLINT |
| DESCRIPCION | VARCHAR(255) |
| COSTO | NUMERIC(16,4) |
| GASTO | NUMERIC(16,4) |
| USUARIO | VARCHAR(32) |

</details>

<details><summary><b>MOVISLA</b> — 14 campos · PK FECHA,TURNO,NOISLA,MAQUINA </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE NOT NULL |
| TURNO | SMALLINT NOT NULL |
| NOISLA | SMALLINT NOT NULL |
| MAQUINA | SMALLINT NOT NULL |
| TIPO_SESION | SMALLINT NOT NULL |
| NICK | VARCHAR(32) NOT NULL |
| CODIGO_VENDEDOR | VARCHAR(36) NOT NULL |
| LECINS | DOUBLE PRECISION |
| LECSALS | DOUBLE PRECISION |
| LECING | DOUBLE PRECISION |
| LECSALG | DOUBLE PRECISION |
| PV | DOUBLE PRECISION |
| PRODUCTO | VARCHAR(36) |
| TRABAJO | SMALLINT |

</details>

<details><summary><b>MOVPAGOS</b> — 3 campos · PK NOREG </summary>

| Campo | Tipo |
|---|---|
| NOREG | INTEGER NOT NULL |
| CODOBLIGACION | VARCHAR(18) NOT NULL |
| NUMEROLETRA | INTEGER |

</details>

<details><summary><b>MOVSERVICIO</b> — 16 campos · PK NROSERVICIO </summary>

| Campo | Tipo |
|---|---|
| NROSERVICIO | INTEGER NOT NULL |
| CODSERVICIO | VARCHAR(18) |
| INGRESO | DATE |
| HORAINGRESO | TIME |
| NOMBRECLIENTE | VARCHAR(255) |
| EDAD | SMALLINT |
| TIPODOCUMENTO | VARCHAR(3) |
| NRODOCUMENTO | VARCHAR(12) |
| PROCEDENCIA | VARCHAR(255) |
| MEDIOTRANSPORTE | VARCHAR(255) |
| DESTINO | VARCHAR(255) |
| MOTIVOVIAJE | VARCHAR(255) |
| RETIRO | DATE |
| HORARETIRO | TIME |
| ESTADO | SMALLINT |
| NICK | VARCHAR(64) |

</details>

<details><summary><b>OBLIGACIONFINANCIERA</b> — 12 campos · PK CODOBLIGACION </summary>

| Campo | Tipo |
|---|---|
| CODOBLIGACION | VARCHAR(18) NOT NULL |
| TIPOOBLIGACION | VARCHAR(12) |
| FECHAPRIMERPAGO | DATE |
| NUMEROCUOTAS | SMALLINT |
| FRECUENCIAPAGO | VARCHAR(18) |
| DIAMESPAGO | SMALLINT |
| TIPOMONEDA | VARCHAR(18) |
| MONTO | NUMERIC(16,6) |
| CODCUENTA | VARCHAR(18) |
| ACREEDOR | VARCHAR(24) |
| DETALLE | VARCHAR(32) |
| FECHAINGRESO | DATE |

</details>

<details><summary><b>PAGOSCONTADO</b> — 6 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| ID | INTEGER NOT NULL |
| DENOMINACION | VARCHAR(240) |
| MONTO | NUMERIC(16,4) |
| REFERENCIA | VARCHAR(8) |
| FECHA | DATE |

</details>

<details><summary><b>PAGOSFACTURAS</b> — 4 campos · PK NOREG </summary>

| Campo | Tipo |
|---|---|
| NOREG | INTEGER NOT NULL |
| SERIEFACTURA | INTEGER NOT NULL |
| NROFACTURA | INTEGER NOT NULL |
| SALDO | NUMERIC(16,6) |

</details>

<details><summary><b>PAGOS_OFICINA</b> — 14 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE |
| TURNO | SMALLINT |
| ISLA | SMALLINT |
| CODIGO_VENDEDOR | VARCHAR(36) |
| NOREG | INTEGER |
| NICK | VARCHAR(32) |
| CLIENTE | VARCHAR(64) |
| GALONES | DOUBLE PRECISION |
| PRODUCTO | VARCHAR(32) |
| PRECIO_OFICINA | DOUBLE PRECISION |
| COBRAR | DOUBLE PRECISION |
| PRECIO_MAQUINA | DOUBLE PRECISION |
| MAQUINA | DOUBLE PRECISION |
| DESCUENTO | DOUBLE PRECISION |

</details>

<details><summary><b>PENALIDADCONTRATO</b> — 5 campos · PK ASIENTO,ITEM </summary>

| Campo | Tipo |
|---|---|
| ASIENTO | BIGINT NOT NULL |
| ITEM | SMALLINT NOT NULL |
| COLUMNA1 | VARCHAR(64) |
| COLUMNA2 | VARCHAR(64) |
| COLUMNA3 | VARCHAR(64) |

</details>

<details><summary><b>PERSONA</b> — 24 campos · PK DNI · Personas (DNI/RUC).</summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(10) NOT NULL |
| TIPODOC | VARCHAR(16) CHARACTER SET NONE |
| NOMBRE | VARCHAR(32) |
| APELLIDOPATERNO | VARCHAR(32) |
| APELLIDOMATERNO | VARCHAR(32) |
| SEXO | VARCHAR(12) |
| ESTADOCIVIL | VARCHAR(12) |
| GRADOINSTRUCCION | VARCHAR(32) |
| ASEGURADO | VARCHAR(3) |
| NROCARNET | VARCHAR(12) |
| FECHANACIMIENTO | DATE |
| LNLUGAR | VARCHAR(32) |
| NACIONALIDAD | VARCHAR(32) |
| LNDEPARTAMENTO | VARCHAR(32) |
| LNPROVINCIA | VARCHAR(32) |
| LNDISTRITO | VARCHAR(32) |
| DMCIUDAD | VARCHAR(32) |
| DIRECCION | VARCHAR(64) |
| TELEFONO | VARCHAR(32) |
| EMAIL | VARCHAR(64) |
| DMDEPARTAMENTO | VARCHAR(32) |
| DMPROVINCIA | VARCHAR(32) |
| DMDISTRITO | VARCHAR(32) |
| FOTO | VARCHAR(255) |

</details>

<details><summary><b>PERSONAJURIDICA</b> — 5 campos · PK RUC </summary>

| Campo | Tipo |
|---|---|
| RUC | VARCHAR(12) NOT NULL |
| RAZONSOCIAL | VARCHAR(128) |
| DIRECCION | VARCHAR(128) |
| TELEFONO | VARCHAR(16) |
| EMAIL | VARCHAR(64) |

</details>

<details><summary><b>PERSONAL</b> — 5 campos · PK CODIGO_VENDEDOR </summary>

| Campo | Tipo |
|---|---|
| CODIGO_VENDEDOR | VARCHAR(36) NOT NULL |
| NOMBRE | VARCHAR(36) |
| APELLIDOPAT | VARCHAR(36) |
| APELLIDOMAT | VARCHAR(36) |
| OTROS | CHAR(18) |

</details>

<details><summary><b>PLANILLAPERSONAL</b> — 3 campos · PK NOREG </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(8) NOT NULL |
| NOREG | INTEGER NOT NULL |
| FECHAVALUTA | DATE |

</details>

<details><summary><b>PRODUCTIVIDADMEDICO</b> — 4 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(11) NOT NULL |
| PAPEL | SMALLINT NOT NULL |
| LINK | VARCHAR(32) |
| FORMULA | VARCHAR(64) |

</details>

<details><summary><b>PROPIEDADES</b> — 10 campos · PK LINK </summary>

| Campo | Tipo |
|---|---|
| LINK | VARCHAR(18) NOT NULL |
| RAZON_SOCIAL | VARCHAR(64) |
| DIRECCION | VARCHAR(64) |
| PROPIETARIO | VARCHAR(64) |
| RUC | VARCHAR(12) |
| TELEFONO | VARCHAR(16) |
| EMAIL | VARCHAR(64) |
| IMAGEN | VARCHAR(124) |
| TIPO_CUENTA | VARCHAR(36) |
| DESPLIEGE | SMALLINT |

</details>

<details><summary><b>PROVEEDOR</b> — 12 campos · PK RUC · Proveedores.</summary>

| Campo | Tipo |
|---|---|
| RUC | VARCHAR(12) NOT NULL |
| RAZONSOCIAL | VARCHAR(256) |
| DIASCREDITO | INTEGER |
| CODCUENTA | VARCHAR(18) |
| LIMITECREDITO | NUMERIC(16,6) |
| CUENTABANCARIA | VARCHAR(64) |
| SERIE | VARCHAR(6) |
| DIRECCION | VARCHAR(128) |
| EMAIL | VARCHAR(36) |
| TELEFONO | VARCHAR(16) |
| CONTACTO | VARCHAR(64) |
| FECHA | DATE |

</details>

<details><summary><b>RECETA</b> — 4 campos · PK DUAL </summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| LINK | VARCHAR(32) |
| PRESCRIPTOR | VARCHAR(64) |
| RECETA | VARCHAR(1024) |

</details>

<details><summary><b>REGISTRO</b> — 43 campos · PK NOREG · Movimientos/asientos (partida doble). Cada operación tiene varias líneas unidas por DUAL; la suma de MONTO de una operación debe ser 0.</summary>

| Campo | Tipo |
|---|---|
| NOREG | INTEGER NOT NULL |
| FECHA | DATE |
| DETALLE | VARCHAR(250) |
| UNIDAD | VARCHAR(18) |
| PRODUCTO | VARCHAR(18) |
| CALCULO | SMALLINT |
| CANCELADO | INTEGER |
| RESTO | SMALLINT |
| TURNO | SMALLINT |
| TIPO_SESION | SMALLINT |
| NICK | VARCHAR(32) |
| CODIGO_VENDEDOR | VARCHAR(36) |
| RESPONSABLE | VARCHAR(32) |
| ULINK | VARCHAR(32) |
| DUAL | INTEGER |
| CANTIDAD | NUMERIC(16,6) |
| PC | NUMERIC(16,6) |
| PV | NUMERIC(16,6) |
| MONTO | NUMERIC(16,6) |
| NUMOP | VARCHAR(16) |
| IGV | NUMERIC(16,6) |
| PU | NUMERIC(16,6) |
| SUBTOTAL | NUMERIC(16,6) |
| PUNTOVENTA | SMALLINT |
| VVUNIT | NUMERIC(16,6) |
| VVITEM | NUMERIC(16,6) |
| TIPOAFECTACION | SMALLINT |
| ITEM | SMALLINT |
| TIPOOPERACION | SMALLINT |
| PU_OR | NUMERIC(12,6) |
| ESPRODUCTO | SMALLINT |
| DNIATIENDE | VARCHAR(11) |
| DNIMEDICO | VARCHAR(11) |
| PAGOXORDENAR | NUMERIC(12,2) |
| PAGOXATENDER | NUMERIC(12,2) |
| RCPNUMOP | VARCHAR(16) |
| REFERENCIA | VARCHAR(255) |
| CODIGOSUNAT | VARCHAR(10) |
| MULTIPLO | SMALLINT |
| PESO | NUMERIC(12,2) |
| PMAYOR | NUMERIC(16,6) |
| FECHADETALLE | COMPUTED BY (FECHA//' '//DETALLE) |
| UNIDADPRODUCTO | COMPUTED BY (UNIDAD//' '//PRODUCTO//'x'//CAST((cast(PV as decimal(10,4))) as VARCHAR(14))) |

</details>

<details><summary><b>REGISTROCOMPRAS</b> — 40 campos · PK DUAL · Cabecera de comprobantes de compra. Se une a REGISTRO por DUAL.</summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| FECHAEMISION | DATE |
| FECHAVENCIMIENTO | DATE |
| TIPOCOMPROBANTE | SMALLINT |
| SERIECO | VARCHAR(8) |
| NUMEROCO | INTEGER |
| TIPODOCPROV | SMALLINT |
| NRODOCPROV | VARCHAR(12) |
| RAZONSOCIALPROV | VARCHAR(128) |
| BASEIMPEXPORTACION | NUMERIC(16,6) |
| IGVEXPORTACION | NUMERIC(16,6) |
| BASEIMPNOGRAVADAS | NUMERIC(16,6) |
| IGVNOGRAVADAS | NUMERIC(16,6) |
| BASEIMPGRAVADAS | NUMERIC(16,6) |
| IGVGRAVADAS | NUMERIC(16,6) |
| VALORNOGRAVADAS | NUMERIC(16,6) |
| IMPORTETOTAL | NUMERIC(16,6) |
| TIPOCAMBIO | NUMERIC(16,6) |
| RCPFECHA | DATE |
| RCPTIPO | VARCHAR(2) |
| RCPSERIE | VARCHAR(8) |
| RCPNUMERO | VARCHAR(16) |
| CANCELADO | BIGINT |
| OBSERVACION | VARCHAR(128) |
| GUIA | VARCHAR(64) |
| ENVIOCONTA | SMALLINT DEFAULT 1 |
| TIPOIGV | SMALLINT |
| TIPOCOSTEO | SMALLINT |
| ENVIOCONTABILIDAD | BIGINT DEFAULT 0 |
| USERID | VARCHAR(32) |
| FECHATURNO | DATE |
| RCPMOTIVO | VARCHAR(2) |
| ENVIOWEB | SMALLINT DEFAULT 0 |
| TIPOPAGO | SMALLINT DEFAULT 1 |
| TIPOMOV | SMALLINT DEFAULT 1 |
| CUENTA | VARCHAR(32) |
| OTROSTRIBUTOS | NUMERIC(16,6) |
| IGVMIXTA | NUMERIC(16,6) |
| BASEIMPMIXTA | NUMERIC(16,6) |
| TIPODESTINO | SMALLINT |

</details>

<details><summary><b>REGISTROVENTAS</b> — 95 campos · PK DUAL · Cabecera de comprobantes de venta (serie, número, cliente, envío SUNAT). Se une a REGISTRO por DUAL.</summary>

| Campo | Tipo |
|---|---|
| DUAL | BIGINT NOT NULL |
| FECHAEMISION | DATE |
| FECHAVENCIMIENTO | DATE |
| TIPOCOMPROBANTE | SMALLINT |
| SERIECO | VARCHAR(8) |
| NUMEROCO | INTEGER |
| TIPODOCUMENTO | VARCHAR(2) |
| NRODOCUMENTO | VARCHAR(12) |
| RAZONNOMBRE | VARCHAR(128) |
| DIRECCION | VARCHAR(128) |
| VEXPORTACION | NUMERIC(16,6) |
| IGVTASA | NUMERIC(12,6) |
| IGVIPM | NUMERIC(16,6) |
| OTROSTRIBUTOS | NUMERIC(16,6) |
| BASEIMPONIBLE | NUMERIC(16,6) |
| INAFECTAS | NUMERIC(16,6) |
| TOTALEXONERADA | NUMERIC(16,6) |
| GRATUITAS | NUMERIC(16,6) |
| TIPODSCTO | SMALLINT |
| DSCTOUNIT | NUMERIC(12,6) |
| DSCTOGLOBAL | NUMERIC(12,2) |
| DESCUENTOS | NUMERIC(16,6) |
| TIPOCARGO | SMALLINT |
| CARGOUNIT | NUMERIC(12,6) |
| CARGOGLOBAL | NUMERIC(12,2) |
| CARGOS | NUMERIC(16,6) |
| IMPORTETOTAL | NUMERIC(16,6) |
| MONEDA | VARCHAR(4) DEFAULT 'PEN' |
| TIPOCAMBIO | NUMERIC(16,6) |
| PERCEPUNIT | NUMERIC(12,6) |
| PERCEPCION | NUMERIC(16,6) |
| TIPOPAGO | SMALLINT |
| RCPFECHA | DATE |
| RCPTIPO | VARCHAR(2) |
| RCPSERIE | VARCHAR(8) |
| RCPNUMERO | VARCHAR(16) |
| MOTIVONOTA | VARCHAR(64) |
| CODIGONOTA | VARCHAR(3) |
| TIPOGUIA | SMALLINT DEFAULT 9 |
| GUIAREMISION | VARCHAR(128) |
| PLACA | VARCHAR(12) |
| FECHATURNO | DATE |
| TURNO | SMALLINT |
| HORA | TIME |
| PUNTOVENTA | SMALLINT |
| MAQUINAVENTA | SMALLINT |
| SITUACION | SMALLINT |
| ENVIOSUNAT | SMALLINT DEFAULT 0 |
| FECHAENVIO | DATE |
| IDSESION | INTEGER |
| CAJERO | VARCHAR(64) |
| AFECTARSTOCK | SMALLINT DEFAULT 1 |
| NPFACTURADO | SMALLINT DEFAULT 0 |
| ENVIOCONTABILIDAD | BIGINT DEFAULT 0 |
| USERID | VARCHAR(32) |
| GLOSA | VARCHAR(128) |
| TRANSPORTABLE | SMALLINT DEFAULT 0 |
| ENVIOWEB | SMALLINT DEFAULT 0 |
| RESOLUCION | SMALLINT DEFAULT 0 |
| ALMACEN | VARCHAR(36) |
| ENTREGA | SMALLINT DEFAULT 0 |
| COMPROBANTEELECTRONICO | SMALLINT DEFAULT 1 |
| ESPECIALIDAD | VARCHAR(12) |
| NROHISTORIA | BIGINT |
| MEDICO | VARCHAR(12) |
| PPCONVENIO | NUMERIC(12,2) |
| CONVENIO | VARCHAR(64) |
| REFERENCIA | VARCHAR(512) |
| DATAVALIDADA | SMALLINT DEFAULT 0 |
| ESTADOPLE | SMALLINT DEFAULT 1 |
| RESUMENID | SMALLINT |
| NROSORTEO | INTEGER |
| TASAICBPER | NUMERIC(12,2) |
| CAT15_ELEM1 | VARCHAR(4) |
| CAT15_ELEM2 | VARCHAR(4) |
| CAT15_ELEM3 | VARCHAR(4) |
| CAT15_ELEM4 | VARCHAR(4) |
| CODDIRECCION | VARCHAR(4) |
| CODLOCALANEXO | VARCHAR(4) |
| PAGOEFECTIVO | NUMERIC(12,2) |
| TIPOCLIENTE | VARCHAR(64) |
| ORDENVENTA | VARCHAR(16) |
| ENVIOWEBSERVICE | SMALLINT DEFAULT 0 |
| TIPOOPERACION | VARCHAR(2) DEFAULT '01' |
| TOTALANTICIPOS | NUMERIC(16,6) |
| NROCUOTAS | SMALLINT |
| IDCRM | INTEGER |
| FECHACREACION | DATE |
| TURNOCREACION | SMALLINT |
| AUTORIZACION | VARCHAR(64) |
| GARANTIA | VARCHAR(16) |
| TELEFONO | VARCHAR(13) |
| NUMPAGO | VARCHAR(32) |
| NROCANJE | INTEGER |
| CUENTA | VARCHAR(32) |

</details>

<details><summary><b>REPRESENTANTELEGAL</b> — 5 campos · PK DNI </summary>

| Campo | Tipo |
|---|---|
| DNI | VARCHAR(10) NOT NULL |
| RUC | VARCHAR(12) NOT NULL |
| CARGO | VARCHAR(18) |
| FECHAINSCRIPCION | DATE |
| ESTADO | VARCHAR(18) |

</details>

<details><summary><b>SALDOSGRIFO</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE |
| PRODUCTO | VARCHAR(16) |
| CANTIDAD | NUMERIC(16,6) |

</details>

<details><summary><b>SESION</b> — 8 campos · PK TURNO,FECHA,TIPO_SESION · Sesiones de trabajo (turno, fecha, tipo de sesión, usuario).</summary>

| Campo | Tipo |
|---|---|
| TURNO | SMALLINT NOT NULL |
| FECHA | DATE NOT NULL |
| TIPO_SESION | SMALLINT NOT NULL |
| NICK | VARCHAR(32) NOT NULL |
| CODIGO_VENDEDOR | VARCHAR(36) NOT NULL |
| OBSERVACIONES | VARCHAR(124) |
| IDSESION | BIGINT |
| PUNTOVENTA | SMALLINT |

</details>

<details><summary><b>SINCRONIZAR</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ESTADO | VARCHAR(64) |
| SDATO | VARCHAR(64) |
| PUNTOVENTA | SMALLINT |

</details>

<details><summary><b>SORTEO</b> — 10 campos · PK NROSORTEO </summary>

| Campo | Tipo |
|---|---|
| NROSORTEO | INTEGER NOT NULL |
| FECHA | DATE |
| HORA | TIME |
| NOMBRE | VARCHAR(127) |
| MINIMOCOMPRA | NUMERIC(12,2) |
| MAXIMOCOMPRA | NUMERIC(12,2) |
| ACTIVO | SMALLINT |
| PUNTOS | NUMERIC(12,2) |
| TIPO | SMALLINT DEFAULT 0 |
| VARIOSTICKETS | SMALLINT DEFAULT 0 |

</details>

<details><summary><b>SUNAT_TABLAS234</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| NRO | VARCHAR(6) |
| DESCRIPCION | VARCHAR(254) |
| TABLA | VARCHAR(8) |

</details>

<details><summary><b>SUPERVISAR</b> — 2 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| CODCUENTA | VARCHAR(18) NOT NULL |
| DETALLE | VARCHAR(36) |

</details>

<details><summary><b>TARIFARIO</b> — 29 campos · PK ID </summary>

| Campo | Tipo |
|---|---|
| ID | INTEGER NOT NULL |
| IDCONVENIO | INTEGER |
| DETALLE | VARCHAR(128) |
| UNIDAD | VARCHAR(18) |
| PRODUCTO | VARCHAR(18) |
| PC | NUMERIC(16,6) |
| PV | NUMERIC(16,6) |
| PU | NUMERIC(16,6) |
| CANTIDAD | NUMERIC(16,6) |
| TIPOISC | SMALLINT |
| TASAISC | NUMERIC(12,6) |
| TIPODSCTO | SMALLINT |
| DSCTOUNIT | NUMERIC(12,6) |
| TIPOCARGO | SMALLINT |
| CARGOUNIT | NUMERIC(12,6) |
| TIPOOPERACION | SMALLINT |
| LINK | VARCHAR(32) |
| ULINK | VARCHAR(32) |
| ESPRODUCTO | SMALLINT DEFAULT 1 |
| PR | NUMERIC(12,6) |
| MINCOMPRA | NUMERIC(12,6) |
| VERSION_IMG | SMALLINT |
| MARCA | VARCHAR(128) |
| RESPONSABLE | VARCHAR(128) |
| SERIE | VARCHAR(5) |
| AFECTOICBPER | SMALLINT |
| CLASIFICADOR | VARCHAR(2) |
| NROLOTE | VARCHAR(32) |
| PRESENTACION | VARCHAR(64) |

</details>

<details><summary><b>TIPOCAMBIO</b> — 8 campos · PK — · Tipo de cambio.</summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE |
| DIA | SMALLINT |
| MES | SMALLINT |
| ANIO | INTEGER |
| MONEDA | VARCHAR(4) |
| ORIGEN | SMALLINT |
| PC | NUMERIC(16,6) |
| PV | NUMERIC(16,6) |

</details>

<details><summary><b>TIPOSPAGOSCONTADO</b> — 3 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ID | INTEGER NOT NULL |
| DENOMINACION | VARCHAR(240) |
| REFERENCIA | VARCHAR(8) |

</details>

<details><summary><b>TIPO_PRECIOS</b> — 8 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| LINK | VARCHAR(18) NOT NULL |
| PRODUCTO | VARCHAR(18) NOT NULL |
| DETALLE | VARCHAR(64) |
| CANTIDAD | NUMERIC(16,4) |
| PRECIO | NUMERIC(16,4) |
| VARIACION | NUMERIC(16,4) |
| TOTAL | NUMERIC(16,4) |
| LINKCOMBO | VARCHAR(18) |

</details>

<details><summary><b>TMPREGISTRO</b> — 44 campos · PK NOREG · Movimientos temporales (pendientes); VREGISTRO une TMPREGISTRO + REGISTRO.</summary>

| Campo | Tipo |
|---|---|
| NOREG | INTEGER NOT NULL |
| FECHA | DATE |
| DETALLE | VARCHAR(250) |
| UNIDAD | VARCHAR(18) |
| PRODUCTO | VARCHAR(18) |
| CALCULO | SMALLINT |
| CANCELADO | INTEGER |
| RESTO | SMALLINT |
| TURNO | SMALLINT |
| TIPO_SESION | SMALLINT |
| NICK | VARCHAR(32) |
| CODIGO_VENDEDOR | VARCHAR(36) |
| RESPONSABLE | VARCHAR(32) |
| ULINK | VARCHAR(32) |
| DUAL | INTEGER |
| FECHADETALLE | VARCHAR(75) |
| CANTIDAD | NUMERIC(16,6) |
| PC | NUMERIC(16,6) |
| PV | NUMERIC(16,6) |
| MONTO | NUMERIC(16,6) |
| UNIDADPRODUCTO | VARCHAR(52) |
| NUMOP | VARCHAR(16) |
| IGV | NUMERIC(16,6) |
| PU | NUMERIC(16,6) |
| TRANSPORTABLE | SMALLINT DEFAULT 0 |
| SUBTOTAL | NUMERIC(16,6) |
| PUNTOVENTA | SMALLINT |
| VVUNIT | NUMERIC(16,6) |
| VVITEM | NUMERIC(16,6) |
| TIPOAFECTACION | SMALLINT |
| ITEM | SMALLINT |
| TIPOOPERACION | SMALLINT |
| PU_OR | NUMERIC(12,6) |
| ESPRODUCTO | SMALLINT |
| DNIATIENDE | VARCHAR(11) |
| DNIMEDICO | VARCHAR(11) |
| PAGOXORDENAR | NUMERIC(12,2) |
| PAGOXATENDER | NUMERIC(12,2) |
| RCPNUMOP | VARCHAR(16) |
| REFERENCIA | VARCHAR(255) |
| CODIGOSUNAT | VARCHAR(10) |
| MULTIPLO | SMALLINT |
| PESO | NUMERIC(12,2) |
| PMAYOR | NUMERIC(16,6) |

</details>

<details><summary><b>TRAMO</b> — 12 campos · PK DUAL,NRO </summary>

| Campo | Tipo |
|---|---|
| DUAL | INTEGER NOT NULL |
| NRO | SMALLINT NOT NULL |
| TUBIGEOORIGEN | VARCHAR(8) |
| TUBIGEODESTINO | VARCHAR(8) |
| TDESCRIPCION | VARCHAR(240) |
| TVRCARGAEFECTIVA | NUMERIC(12,2) |
| TCONFIGURACIONVEHICULAR | VARCHAR(8) |
| TCARGAUTIL | NUMERIC(12,2) |
| TCARGAEFECTIVA | NUMERIC(12,2) |
| TFACTORRETORNOALVACIO | SMALLINT |
| TVPRCARAUTILNOMINAL | NUMERIC(12,2) |
| TVRTONELADAMETRICA | NUMERIC(12,2) |

</details>

<details><summary><b>TRANSFERENCIA</b> — 7 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| FECHA | DATE |
| TURNO | VARCHAR(32) |
| NICK | VARCHAR(32) |
| CODORIGEN | VARCHAR(24) |
| CTAORIGEN | VARCHAR(64) |
| CODDESTINO | VARCHAR(24) |
| CTADESTINO | VARCHAR(32) |

</details>

<details><summary><b>TRANSPORTE</b> — 10 campos · PK CODCUENTA </summary>

| Campo | Tipo |
|---|---|
| CODCUENTA | VARCHAR(16) NOT NULL |
| FLETE_UNITARIO | NUMERIC(16,6) |
| FLETE_CARGA | NUMERIC(16,6) |
| DESCRIPCION | VARCHAR(128) |
| PLACA | VARCHAR(128) |
| MARCA | VARCHAR(65) |
| CERTIFICADO_INSCRIPCION | VARCHAR(18) |
| NRO_LICENCIA_CONDUCIR | VARCHAR(12) |
| NOMBRE_CONDUCTOR | VARCHAR(96) |
| DNIS | VARCHAR(64) |

</details>

<details><summary><b>UBIGEO</b> — 5 campos · PK NRO · Ubigeo (Catálogo 13).</summary>

| Campo | Tipo |
|---|---|
| NRO | INTEGER NOT NULL |
| CODDPTO | VARCHAR(4) |
| CODPROVINCIA | VARCHAR(4) |
| CODDISTRITO | VARCHAR(4) |
| NOMBRE | VARCHAR(128) |

</details>

<details><summary><b>UNIDADESUNECE</b> — 5 campos · PK UNIDAD · Unidades de medida UN/ECE Rec. 20 (Catálogo 03 SUNAT): NIU, ZZ, KGM…</summary>

| Campo | Tipo |
|---|---|
| UNIDAD | VARCHAR(4) NOT NULL |
| DENOMINACION | VARCHAR(255) |
| UNIDADLOCAL | VARCHAR(8) |
| DENOMINACIONLOCAL | VARCHAR(255) |
| VISIBILIDAD | SMALLINT |

</details>

<details><summary><b>VALORES</b> — 23 campos · PK ASIENTO </summary>

| Campo | Tipo |
|---|---|
| ASIENTO | BIGINT NOT NULL |
| TIPOVALOR | VARCHAR(16) |
| NROVALOR | VARCHAR(16) |
| REFGIRADOR | VARCHAR(16) |
| FECHAGIRO | DATE |
| LUGARGIRO | VARCHAR(64) |
| FECHAVECIMIENTO | DATE |
| MONEDA | VARCHAR(10) |
| BANCO | VARCHAR(18) |
| OFICINA | VARCHAR(24) |
| NUMEROCUENTA | VARCHAR(64) |
| DC | VARCHAR(12) |
| IMPORTE | NUMERIC(12,2) |
| ACEPTANTE | VARCHAR(254) |
| DOMICILIO | VARCHAR(254) |
| LOCALIDAD | VARCHAR(127) |
| DNIRUC | VARCHAR(12) |
| TELEFONO | VARCHAR(18) |
| AVACEPTANTE | VARCHAR(254) |
| AVDOMICILIO | VARCHAR(254) |
| AVLOCALIDAD | VARCHAR(127) |
| AVDNIRUC | VARCHAR(12) |
| AVTELEFONO | VARCHAR(18) |

</details>

<details><summary><b>VERSIONES</b> — 4 campos · PK — </summary>

| Campo | Tipo |
|---|---|
| ARCHIVO | VARCHAR(64) |
| MODIFICADO | VARCHAR(64) |
| REINICIO | SMALLINT |
| PRIORIDAD | SMALLINT |

</details>
