# Prompts – Rol 1: Base de datos y arquitectura (Miguel Andy Quispe Chavez)

Formato del curso: Rol / Contexto / Tarea / Restricciones / Resultado. Una etapa por prompt y un commit por etapa.

## 1. Arquitectura
- **Rol:** Arquitecto de software experto en Laravel 12 y Firebird 3.0.
- **Contexto:** CLAUDE.md, enunciado, PLAN_EXAMEN.md y cifrado.pas. Hosting barato donde Laravel es lento; login con FBUSERSV4 y cifrado propio (no bcrypt). Requisitos a, b, c y d.
- **Tarea:** Evaluar MVC, MVP, por capas y microservicios; verificar si la arquitectura actual responde; optimizaciones para hosting barato; justificar el descarte de Docker/microservicios.
- **Restricciones:** Solo documentar, sin modificar código.
- **Resultado:** `docs/ARQUITECTURA.md` (comparación, decisión, diagrama mermaid, matriz por requisito, optimizaciones).

## 2. Traslados entre almacenes (requisito c)
- **Rol:** Programador experto en Laravel 12 y Firebird 3.0.
- **Contexto:** formTraslados.jpg, traslados.xlsx y el estilo de AjustarStock.php.
- **Tarea:** Servicio y endpoint de traslado que inserten en una transacción las 3 líneas del legacy (TRASLADO A / TRASLADO DE / Dif. por traslado), DUAL = NOREG de la línea 1, TIPO_SESION 30, suma de MONTO 0.
- **Restricciones:** Validar origen ≠ destino, productos y stock (WITH LOCK); no tocar CUENTAS.CANTIDAD; sin vista ni pruebas.
- **Resultado:** Probado en tinker con rollback: las 3 líneas coinciden campo por campo con traslados.xlsx (se corrigió PU = CUENTAS.PU). Se integró la implementación equivalente de main.

## 3. Consultas SQL y documentación de la base
- **Rol:** Experto en bases de datos Firebird 3.0.
- **Contexto:** DICCIONARIO_DATOS.md, store_ddl.sql y los Excel del legacy.
- **Tarea:** Consultas de usuarios/roles, almacenes, buscador por ';', contrapartidas del legacy, cuadre de asientos y comparación web vs legacy; documentar tablas, triggers, GENNROREG y formatos (requisito d).
- **Restricciones:** Solo SELECT.
- **Resultado:** `database/sql/consultas_examen.sql` y `docs/BASE_DATOS.md`.

## 4. Usuario de prueba ALMACEN
- **Tarea:** Seeder que cree ALMACEN.PRUEBA / Bodega2025 en FBUSERSV4 con la clave cifrada por `CifradoLegacy` (la base no trae usuarios ALMACEN).
- **Restricciones:** Idempotente y solo manual (`php artisan db:seed --class=UsuarioAlmacenSeeder`), nunca en la base del cliente.
- **Resultado:** `database/seeders/UsuarioAlmacenSeeder.php`.

## 5. Documentación de entrega
- **Tarea:** README con integrantes y roles, capturas, estructura del repositorio y uso de IA; actualizar PRUEBAS.md con las correcciones finales.
