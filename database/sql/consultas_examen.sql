/*
=====================================================================================
 consultas_examen.sql  -  Market Campo Verde (Examen Final, Grupo A)
 Base: STORE.FDB (Firebird 3.0, dialecto 3, WIN1252)

 SOLO SELECT. Nada de INSERT/UPDATE/DELETE ni DDL: se pueden ejecutar sin riesgo
 en FlameRobin / isql contra STORE_PRUEBAS.FDB (o la real, solo lectura).

 Los valores entre dos puntos (:almacen, :dual ...) son parametros: FlameRobin los
 pide al ejecutar; en isql reemplazarlos por el literal. Los literales de ejemplo
 salen de docs/legacy/salidas.xlsx y traslados.xlsx.
=====================================================================================
*/


/* ===================================================================================
   1) USUARIOS Y ROLES (requisito a)
   FBUSERSV4: NICK = usuario (PK), CATEGORIA = rol (ADMIN / ALMACEN ...),
   PERMISOS = permisos finos del legacy. CLAVE esta cifrada con cifrado.pas
   (sustitucion caracter a caracter) y NO se lista aqui.
   =================================================================================== */
SELECT TRIM(NICK)      AS NICK,
       TRIM(CATEGORIA) AS CATEGORIA,
       TRIM(PERMISOS)  AS PERMISOS
  FROM FBUSERSV4
 ORDER BY CATEGORIA, NICK;

/* 1b) Roles existentes y cuantos usuarios tiene cada uno (confirma que existen
       exactamente 'ADMIN' y 'ALMACEN' y como estan escritos: mayusculas, tildes). */
SELECT TRIM(CATEGORIA) AS CATEGORIA, COUNT(*) AS USUARIOS
  FROM FBUSERSV4
 GROUP BY TRIM(CATEGORIA)
 ORDER BY 1;

/* 1c) Usuario concreto para probar el login. La validacion es en PHP:
       encriptasimple2(clave_ingresada) = TRIM(CLAVE). CLAVE es VARCHAR(18). */
SELECT TRIM(NICK) AS NICK, TRIM(CATEGORIA) AS CATEGORIA, TRIM(CLAVE) AS CLAVE_CIFRADA,
       TRIM(NOMBRE) AS NOMBRE, TRIM(APELLIDOPAT) AS APELLIDOPAT
  FROM FBUSERSV4
 WHERE NICK = :nick;


/* ===================================================================================
   2) ALMACENES Y PRODUCTOS DE UN ALMACEN (requisitos b y c)
   Los almacenes son cuentas hijas de la cuenta 208 (CUENTAS.ULINK = '208').
   Los productos de un almacen son cuentas con ULINK = LINK del almacen y ESPRODUCTO = 1.
   Ejemplo: '20801' = Market Campo Verde.
   =================================================================================== */
SELECT LINK, DETALLE
  FROM CUENTAS
 WHERE ULINK = '208'
 ORDER BY LINK;

/* 2b) Productos de un almacen: stock (CANTIDAD), costo (PC), precio de venta (PV). */
SELECT FIRST 100
       NOREG, LINK, PRODUCTO, DETALLE, UNIDAD, CANTIDAD, PC, PV
  FROM CUENTAS
 WHERE ULINK = :almacen          -- ej. '20801'
   AND ESPRODUCTO = 1
 ORDER BY DETALLE;

/* 2c) Cantidad de productos por almacen (control rapido). */
SELECT a.LINK, a.DETALLE AS ALMACEN, COUNT(p.NOREG) AS PRODUCTOS
  FROM CUENTAS a
  LEFT JOIN CUENTAS p ON p.ULINK = a.LINK AND p.ESPRODUCTO = 1
 WHERE a.ULINK = '208'
 GROUP BY a.LINK, a.DETALLE
 ORDER BY a.LINK;


/* ===================================================================================
   3) BUSCADOR POR TERMINOS SEPARADOS POR ';' (formSalidas / formTraslados / Buscador.jpg)
   El texto 'ajinomen;gallina' se divide por ';' y CADA termino debe cumplirse (AND).
   CONTAINING en Firebird NO distingue mayusculas/minusculas.
   Cada termino coincide si esta contenido en DETALLE o es igual al codigo PRODUCTO.
   =================================================================================== */

/* 3a) Ejemplo fijo: 'ajinomen;gallina' dentro del almacen 20801. */
SELECT FIRST 50
       NOREG, LINK, PRODUCTO, DETALLE, PV AS PRECIO, CANTIDAD AS STOCK, UNIDAD
  FROM CUENTAS
 WHERE ULINK = '20801'
   AND ESPRODUCTO = 1
   AND (DETALLE CONTAINING 'ajinomen' OR PRODUCTO = 'ajinomen')
   AND (DETALLE CONTAINING 'gallina'  OR PRODUCTO = 'gallina')
 ORDER BY DETALLE;

/* 3b) Forma pedida en el enunciado (solo DETALLE). */
SELECT FIRST 50 NOREG, LINK, DETALLE, PV, CANTIDAD, UNIDAD
  FROM CUENTAS
 WHERE ULINK = '20801'
   AND ESPRODUCTO = 1
   AND DETALLE CONTAINING 'ajinomen'
   AND DETALLE CONTAINING 'gallina'
 ORDER BY DETALLE;

/* 3c) Busqueda por codigo de barras (un solo termino numerico). */
SELECT NOREG, LINK, PRODUCTO, DETALLE, PV, CANTIDAD
  FROM CUENTAS
 WHERE ULINK = '20801' AND ESPRODUCTO = 1
   AND PRODUCTO = '7401005914546';

/* 3d) Buscar en TODOS los almacenes (los LINK de productos cuelgan de 208xx). */
SELECT FIRST 50
       c.ULINK AS ALMACEN, a.DETALLE AS NOMBRE_ALMACEN,
       c.LINK, c.DETALLE, c.PV, c.CANTIDAD
  FROM CUENTAS c
  JOIN CUENTAS a ON a.LINK = c.ULINK AND a.ULINK = '208'
 WHERE c.ESPRODUCTO = 1
   AND c.DETALLE CONTAINING 'ajinomen'
   AND c.DETALLE CONTAINING 'gallina'
 ORDER BY c.ULINK, c.DETALLE;


/* ===================================================================================
   4) CUENTAS CONTRAPARTIDA DEL LEGACY POR TIPO DE MOVIMIENTO (entradas/salidas)
   En REGISTRO con TIPO_SESION = 3 (almacen), la linea de contrapartida es la que NO
   afecta a un producto (ULINK no empieza con '208'). El DETALLE empieza con el tipo de
   movimiento ('Merma', 'Salidas', 'Sobrantes'...); los primeros 25 caracteres lo
   identifican. Resultado: que cuenta usa el legacy para cada tipo (ej. Merma = 593109).
   =================================================================================== */
SELECT r.ULINK                          AS CUENTA_CONTRAPARTIDA,
       c.DETALLE                        AS NOMBRE_CUENTA,
       SUBSTRING(r.DETALLE FROM 1 FOR 25) AS PREFIJO_DETALLE,
       COUNT(*)                         AS LINEAS,
       SUM(CASE WHEN r.CANTIDAD > 0 THEN 1 ELSE 0 END) AS CON_CANTIDAD_POSITIVA,
       SUM(CASE WHEN r.CANTIDAD < 0 THEN 1 ELSE 0 END) AS CON_CANTIDAD_NEGATIVA
  FROM REGISTRO r
  LEFT JOIN CUENTAS c ON c.LINK = r.ULINK
 WHERE r.TIPO_SESION = 3
   AND r.ULINK NOT STARTING WITH '208'
 GROUP BY r.ULINK, c.DETALLE, SUBSTRING(r.DETALLE FROM 1 FOR 25)
 ORDER BY LINEAS DESC;

/* 4b) Version resumida: solo la cuenta y cuantas lineas la usan. */
SELECT r.ULINK, c.DETALLE, COUNT(*) AS LINEAS
  FROM REGISTRO r
  LEFT JOIN CUENTAS c ON c.LINK = r.ULINK
 WHERE r.TIPO_SESION = 3
   AND r.ULINK NOT STARTING WITH '208'
 GROUP BY r.ULINK, c.DETALLE
 ORDER BY LINEAS DESC;

/* 4c) Valores fijos que usa el legacy en esas lineas (TURNO, NICK, CALCULO, CANCELADO...),
       para confirmar que el web debe grabar lo mismo. */
SELECT r.TURNO, r.CALCULO, r.CANCELADO, r.RESTO, r.ESPRODUCTO, r.ITEM, COUNT(*) AS LINEAS
  FROM REGISTRO r
 WHERE r.TIPO_SESION = 3
   AND r.ULINK NOT STARTING WITH '208'
 GROUP BY r.TURNO, r.CALCULO, r.CANCELADO, r.RESTO, r.ESPRODUCTO, r.ITEM
 ORDER BY LINEAS DESC;


/* ===================================================================================
   5) VERIFICAR QUE UN ASIENTO CUADRA (requisito d)
   Regla: la suma de MONTO de todas las lineas que comparten DUAL debe ser 0.
   OJO: en salidas el DUAL es un GEN_ID propio (no coincide con ninguna linea); en
   traslados y ajustes el DUAL es el NOREG de la primera linea. En ambos casos se
   agrupa por la columna DUAL.
   =================================================================================== */

/* 5a) Un DUAL concreto (ej. salida: 642952; traslado: 642955). */
SELECT DUAL, COUNT(*) AS LINEAS, SUM(MONTO) AS SUMA_MONTO,
       CASE WHEN SUM(MONTO) = 0 THEN 'CUADRA' ELSE 'DESCUADRADO' END AS ESTADO
  FROM REGISTRO
 WHERE DUAL = :dual
 GROUP BY DUAL;

/* 5b) Busca TODOS los asientos descuadrados creados recientemente (rango de NOREG).
       Debe devolver 0 filas. */
SELECT DUAL, COUNT(*) AS LINEAS, SUM(MONTO) AS SUMA_MONTO
  FROM REGISTRO
 WHERE NOREG >= :noreg_desde          -- ej. 642950
   AND DUAL IS NOT NULL
 GROUP BY DUAL
HAVING SUM(MONTO) <> 0;

/* 5c) Lo mismo, pero solo asientos del sistema web: por usuario y tipo de sesion
       (3 = entradas/salidas/ajustes, 30 = traslados) desde una fecha. */
SELECT DUAL, TIPO_SESION, MIN(NICK) AS NICK, COUNT(*) AS LINEAS, SUM(MONTO) AS SUMA_MONTO
  FROM REGISTRO
 WHERE FECHA >= :fecha_desde AND TIPO_SESION IN (3, 30)
 GROUP BY DUAL, TIPO_SESION
HAVING SUM(MONTO) <> 0;

/* 5d) Coherencia stock: CUENTAS.CANTIDAD debe ser SUM(REGISTRO.CANTIDAD) (lo hacen los
       triggers RECALCULO_*). Para un producto: ambas columnas deben coincidir. */
SELECT c.LINK, c.DETALLE, c.CANTIDAD AS STOCK_CUENTAS,
       (SELECT COALESCE(SUM(r.CANTIDAD), 0) FROM REGISTRO r WHERE r.ULINK = c.LINK) AS STOCK_REGISTRO
  FROM CUENTAS c
 WHERE c.LINK = :link;


/* ===================================================================================
   6) COMPARAR REGISTROS DEL WEB CONTRA LOS DEL LEGACY PARA UN DUAL (requisito d)
   El analista extrajo los asientos con:  select * from registro where dual = ?
   =================================================================================== */

/* 6a) Todas las columnas de un asiento, en orden de insercion (equivale al Excel).
       FECHADETALLE y UNIDADPRODUCTO son COMPUTED BY: salen calculadas, no se insertan. */
SELECT * FROM REGISTRO WHERE DUAL = :dual ORDER BY NOREG;

/* 6b) Vista compacta de las columnas que importan para la compatibilidad. */
SELECT NOREG, FECHA, DETALLE, CHAR_LENGTH(DETALLE) AS LARGO_DETALLE, UNIDAD, PRODUCTO,
       TIPO_SESION, TURNO, CANCELADO, RESTO, ITEM, ESPRODUCTO, NICK, CODIGO_VENDEDOR,
       ULINK, DUAL, CANTIDAD, PC, PV, PU, PU_OR, IGV, MONTO, SUBTOTAL
  FROM REGISTRO
 WHERE DUAL = :dual
 ORDER BY NOREG;

/* 6c) Comparacion linea por linea: asiento LEGACY (:dual_legacy) frente a asiento WEB
       (:dual_web). Se emparejan por posicion (1a, 2a, 3a linea por NOREG) y se compara
       cada campo salvo los que cambian por naturaleza (NOREG, DUAL, FECHA, NICK).
       Resultado: una fila por linea; las columnas DIF_* valen 1 cuando difieren.
       Para que DETALLE/PRODUCTO coincidan, probar con el mismo producto y documento. */
WITH L AS (
  SELECT ROW_NUMBER() OVER (ORDER BY NOREG) AS POS, r.*
    FROM REGISTRO r
   WHERE r.DUAL = :dual_legacy
), W AS (
  SELECT ROW_NUMBER() OVER (ORDER BY NOREG) AS POS, r.*
    FROM REGISTRO r
   WHERE r.DUAL = :dual_web
)
SELECT COALESCE(L.POS, W.POS) AS LINEA,
       L.NOREG AS NOREG_LEGACY, W.NOREG AS NOREG_WEB,
       CASE WHEN L.DETALLE         IS DISTINCT FROM W.DETALLE         THEN 1 ELSE 0 END AS DIF_DETALLE,
       CASE WHEN L.UNIDAD          IS DISTINCT FROM W.UNIDAD          THEN 1 ELSE 0 END AS DIF_UNIDAD,
       CASE WHEN L.PRODUCTO        IS DISTINCT FROM W.PRODUCTO        THEN 1 ELSE 0 END AS DIF_PRODUCTO,
       CASE WHEN L.ULINK           IS DISTINCT FROM W.ULINK           THEN 1 ELSE 0 END AS DIF_ULINK,
       CASE WHEN L.TIPO_SESION     IS DISTINCT FROM W.TIPO_SESION     THEN 1 ELSE 0 END AS DIF_TIPO_SESION,
       CASE WHEN L.TURNO           IS DISTINCT FROM W.TURNO           THEN 1 ELSE 0 END AS DIF_TURNO,
       CASE WHEN L.CALCULO         IS DISTINCT FROM W.CALCULO         THEN 1 ELSE 0 END AS DIF_CALCULO,
       CASE WHEN L.CANCELADO       IS DISTINCT FROM W.CANCELADO       THEN 1 ELSE 0 END AS DIF_CANCELADO,
       CASE WHEN L.RESTO           IS DISTINCT FROM W.RESTO           THEN 1 ELSE 0 END AS DIF_RESTO,
       CASE WHEN L.ITEM            IS DISTINCT FROM W.ITEM            THEN 1 ELSE 0 END AS DIF_ITEM,
       CASE WHEN L.ESPRODUCTO      IS DISTINCT FROM W.ESPRODUCTO      THEN 1 ELSE 0 END AS DIF_ESPRODUCTO,
       CASE WHEN L.CODIGO_VENDEDOR IS DISTINCT FROM W.CODIGO_VENDEDOR THEN 1 ELSE 0 END AS DIF_CODIGO_VENDEDOR,
       CASE WHEN L.RESPONSABLE     IS DISTINCT FROM W.RESPONSABLE     THEN 1 ELSE 0 END AS DIF_RESPONSABLE,
       CASE WHEN L.NUMOP           IS DISTINCT FROM W.NUMOP           THEN 1 ELSE 0 END AS DIF_NUMOP,
       CASE WHEN L.CANTIDAD        IS DISTINCT FROM W.CANTIDAD        THEN 1 ELSE 0 END AS DIF_CANTIDAD,
       CASE WHEN L.PC              IS DISTINCT FROM W.PC              THEN 1 ELSE 0 END AS DIF_PC,
       CASE WHEN L.PV              IS DISTINCT FROM W.PV              THEN 1 ELSE 0 END AS DIF_PV,
       CASE WHEN L.PU              IS DISTINCT FROM W.PU              THEN 1 ELSE 0 END AS DIF_PU,
       CASE WHEN L.PU_OR           IS DISTINCT FROM W.PU_OR           THEN 1 ELSE 0 END AS DIF_PU_OR,
       CASE WHEN L.IGV             IS DISTINCT FROM W.IGV             THEN 1 ELSE 0 END AS DIF_IGV,
       CASE WHEN L.MONTO           IS DISTINCT FROM W.MONTO           THEN 1 ELSE 0 END AS DIF_MONTO,
       CASE WHEN L.SUBTOTAL        IS DISTINCT FROM W.SUBTOTAL        THEN 1 ELSE 0 END AS DIF_SUBTOTAL,
       CASE WHEN L.TIPOOPERACION   IS DISTINCT FROM W.TIPOOPERACION   THEN 1 ELSE 0 END AS DIF_TIPOOPERACION
  FROM L
  FULL OUTER JOIN W ON W.POS = L.POS
 ORDER BY 1;

/* 6d) Resumen de una sola fila: cuantas lineas tiene cada asiento y sus sumas.
       Legacy y web deben tener el mismo numero de lineas, y ambas sumas deben ser 0. */
SELECT 'LEGACY' AS ORIGEN, COUNT(*) AS LINEAS, SUM(MONTO) AS SUMA_MONTO, SUM(CANTIDAD) AS SUMA_CANTIDAD
  FROM REGISTRO WHERE DUAL = :dual_legacy
UNION ALL
SELECT 'WEB', COUNT(*), SUM(MONTO), SUM(CANTIDAD)
  FROM REGISTRO WHERE DUAL = :dual_web;

/* 6e) Los DETALLE no deben superar 64 caracteres (limite que respeta el legacy). */
SELECT NOREG, DUAL, CHAR_LENGTH(DETALLE) AS LARGO, DETALLE
  FROM REGISTRO
 WHERE DUAL = :dual
   AND CHAR_LENGTH(DETALLE) > 64;

/* 6f) Ultimos asientos grabados por el sistema web (usuario/tipo de sesion), para
       localizar el DUAL a comparar. */
SELECT FIRST 20 DUAL, TIPO_SESION, MIN(FECHA) AS FECHA, MIN(NICK) AS NICK,
       COUNT(*) AS LINEAS, SUM(MONTO) AS SUMA_MONTO
  FROM REGISTRO
 WHERE TIPO_SESION IN (3, 30)
 GROUP BY DUAL, TIPO_SESION
 ORDER BY DUAL DESC;
