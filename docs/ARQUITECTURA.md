# ARQUITECTURA – Sistema de inventarios Market Campo Verde (Grupo A)

> Documento de decisión de arquitectura (solo documentación; no modifica código).
> Fuentes: `AS Examen Final.docx`, `PLAN_EXAMEN.md`, `legacy/cifrado.pas`, `CLAUDE.md` y el código actual del repositorio.

## 1. Requisitos del cliente y restricciones

| Id | Requisito | Implicancia arquitectónica |
|----|-----------|----------------------------|
| a | Login con el usuario/clave del sistema anterior; ADMIN todo, ALMACEN solo ajuste de stock, traslados y almacenes | Autenticación contra `FBUSERSV4` con cifrado propio (`cifrado.pas`, sustitución carácter a carácter), **no bcrypt**; autorización por rol (`CATEGORIA`) |
| b | Registrar entradas y salidas desde celular o tablet | Vistas responsivas (mobile first); operación atómica en servidor |
| c | Traslado de producto entre almacenes | Regla de negocio de 3 líneas en `REGISTRO`; buscador por almacén |
| d | Registros compatibles con el sistema legacy | Solo `INSERT` en `REGISTRO`, mismos campos/signos/`TIPO_SESION`/`DUAL`/`DETALLE`; suma de `MONTO` por `DUAL` = 0; triggers recalculan `CUENTAS.CANTIDAD` |
| — | Hosting barato donde Laravel se vuelve lento | Mínimo consumo de CPU/RAM/disco, sin procesos residentes, sin servicios extra |
| — | Base Firebird 3.0 legacy que **no se puede alterar** | Acceso a datos con SQL directo; sin migraciones sobre tablas legacy |

Restricciones de equipo: 4 personas, ~2 h de desarrollo, base de datos intocable.

## 2. Comparación de arquitecturas

Escala: ✅ cumple bien · 🟡 cumple con matices · ❌ no conviene.

| Criterio | MVC | MVP | Por capas | Microservicios |
|----------|-----|-----|-----------|----------------|
| Idea central | Modelo–Vista–Controlador: el controlador recibe la petición y arma la vista | Presentador intermedia entre vista (pasiva) y modelo; la vista no conoce al modelo | Responsabilidades apiladas: presentación → lógica → datos; cada capa solo habla con la inferior | Un servicio desplegable por capacidad de negocio, comunicados por red |
| Encaje con Laravel/Blade | ✅ Es el patrón nativo del framework | ❌ Exige vistas pasivas e interfaces por vista; Blade no está pensado así | ✅ Se apoya sobre MVC añadiendo la capa de servicios | ❌ Laravel no lo necesita; duplicaría framework por servicio |
| Mantenibilidad | 🟡 Sin disciplina, la lógica acaba en controladores/modelos ("controlador gordo") | 🟡 Alta testabilidad, pero mucho código repetitivo | ✅ Reglas de negocio aisladas y reutilizables (`app/Services/...`) | 🟡 Cada servicio es simple, pero el conjunto es complejo |
| Reglas de inventario (partida doble, `DUAL`, suma 0) | 🟡 Tentación de ponerlas en el controlador | 🟡 Irían al presentador, mezcladas con la UI | ✅ Viven en la capa de servicios, con una transacción por operación | ❌ Transacción distribuida para un asiento que debe sumar 0 |
| Login legacy (`FBUSERSV4`, cifrado propio) | ✅ | ✅ | ✅ Se encapsula en un *UserProvider* + `CifradoLegacy` sin tocar la BD | ❌ Añade un servicio de autenticación y tokens |
| Atomicidad (rollback de `REGISTRO`) | ✅ | ✅ | ✅ `DB::transaction` en un solo punto | ❌ Requeriría sagas/compensaciones |
| Rendimiento en hosting barato | ✅ | 🟡 Más objetos por petición | ✅ Una sola aplicación, un solo proceso PHP | ❌ Varias apps, red entre ellas, más RAM y CPU |
| Despliegue (FTP/cPanel) | ✅ | ✅ | ✅ Un solo directorio | ❌ Necesita contenedores/orquestación |
| Pruebas | 🟡 | ✅ | ✅ Los servicios se prueban sin HTTP | 🟡 Pruebas de integración entre servicios |
| Esfuerzo (4 personas, 2 h) | ✅ Bajo | ❌ Alto | ✅ Bajo (ya existe el esqueleto) | ❌ Muy alto |
| Escala del problema (1 market, pocos usuarios) | ✅ | 🟡 | ✅ | ❌ Sobredimensionado |

Alternativa también evaluada: **PHP puro con MVC propio**. Sería más liviano que Laravel, pero obligaría a reescribir ruteo, validación, CSRF, sesiones y la capa Firebird ya resueltos (`App\Database\FirebirdConnection`, `AjustarStock`, `LineasMovimiento`) en un plazo de 2 h 45 min; el riesgo supera la ganancia, y el rendimiento se recupera con las optimizaciones de la sección 6.

## 3. Decisión

**Arquitectura por capas con MVC ligero sobre Laravel 12 (se mantiene el proyecto actual):**

> Presentación (vistas Blade responsivas) → Controladores → Servicios de dominio → Acceso a datos (conexión `firebird`, SQL directo) → Firebird 3.0 `STORE.FDB`.

Justificación:

1. **MVC ya es el patrón de Laravel**; la capa de servicios añade lo que MVC por sí solo no resuelve: un lugar único para las reglas de inventario (formatos de `REGISTRO`, `DUAL`, suma 0, transacción) y para el login legacy.
2. **Requisito d**: como `REGISTRO` es de solo inserción y debe ser idéntico al legacy, concentrar su construcción en `LineasMovimiento` / servicios permite probarlo contra `salidas.xlsx` y `traslados.xlsx` sin pasar por HTTP.
3. **Requisito a**: el cifrado no estándar se aísla en una clase (`App\Support\CifradoLegacy`) y un *UserProvider*; el resto del sistema usa `Auth` y middleware de roles como siempre.
4. **Hosting barato**: una sola aplicación PHP, sin procesos residentes; la lentitud se ataca con configuración (sección 6), no con otra arquitectura.
5. **Equipo y plazo**: cada rol trabaja en una capa distinta (BD/docs, Front, Laravel, Pruebas) con mínimo solapamiento de archivos.

### Por qué se descartan las demás

- **MVP**: su ventaja (vista pasiva y presentador testeable) no compensa el código extra; Blade no tiene el modelo de eventos de una UI de escritorio y las pruebas de servicios ya cubren la lógica.
- **Microservicios**: el negocio es pequeño y **transaccional**: un asiento de 2–3 líneas debe confirmarse o revertirse junto. Separar servicios exigiría sagas o transacciones distribuidas sobre una única base Firebird. Además multiplican el consumo de RAM/CPU (exactamente lo que falla en el hosting barato), requieren red entre servicios, observabilidad y despliegues múltiples. No hay equipos independientes ni cargas dispares que justifiquen escalar por separado.
- **Docker**: el hosting compartido/barato normalmente no permite contenedores ni acceso root; añade una capa de virtualización que consume memoria y no mejora la velocidad. El despliegue es subir archivos (Git/FTP/USB) y ejecutar unos pocos comandos Artisan. Docker puede servir en desarrollo, pero no es parte de la solución de producción.

## 4. Diagrama de capas

```mermaid
flowchart TB
    subgraph CLI["Cliente (celular / tablet / PC)"]
        NAV["Navegador móvil"]
    end

    subgraph PRES["1. Presentación"]
        VIEWS["Vistas Blade responsivas<br/>layouts/app.blade.php<br/>login · entradas/salidas · traslados · ajuste de stock · buscador modal<br/>JS simple, CSS propio (sin Node/Vite)"]
    end

    subgraph CTRL["2. Control / Aplicación"]
        MW["Middleware: auth · rol (ADMIN, ALMACEN) · CSRF · throttle"]
        CON["Controladores<br/>LoginController · MovimientoController · TrasladoController<br/>AjusteStockController · AlmacenController"]
        REQ["Validación de entrada (FormRequest / validate)"]
    end

    subgraph DOM["3. Servicios de dominio"]
        AUTH["Auth: LegacyUserProvider + CifradoLegacy<br/>(encriptasimple2 de cifrado.pas)"]
        SRV["Almacen: RegistrarSalidaEntrada · RegistrarTraslado<br/>AjustarStock · BuscarProductos"]
        LIN["LineasMovimiento + Support (Formato, TipoSesion)<br/>DETALLE ≤ 64 car. · DUAL · signos · suma MONTO = 0"]
    end

    subgraph DATA["4. Acceso a datos"]
        CONN["Conexión 'firebird' (FirebirdConnection, PDO)<br/>SQL directo · transacción · SELECT … WITH LOCK<br/>GEN_ID(GENNROREG,1)"]
    end

    subgraph DB["Firebird 3.0 — STORE.FDB (legacy, sin alterar)"]
        T1[("FBUSERSV4<br/>NICK · CLAVE · CATEGORIA")]
        T2[("CUENTAS<br/>productos · almacenes")]
        T3[("REGISTRO<br/>solo INSERT")]
        TRG{{"Triggers RECALCULO_*<br/>actualizan CANTIDAD y MONTO"}}
    end

    NAV -->|HTTPS| VIEWS
    VIEWS --> MW --> CON
    CON --> REQ
    CON --> AUTH
    CON --> SRV
    SRV --> LIN
    AUTH --> CONN
    SRV --> CONN
    CONN --> T1
    CONN --> T2
    CONN --> T3
    T3 -.dispara.-> TRG
    TRG -.actualiza.-> T2
```

Regla de dependencia: cada capa solo llama a la inmediatamente inferior; los controladores **no** escriben SQL ni arman líneas de `REGISTRO`; los servicios **no** conocen `Request` ni Blade.

## 5. Cómo cada capa atiende los requisitos

| Capa | a) Login y roles | b) Entradas/Salidas (celular/tablet) | c) Traslados | d) Compatibilidad con legacy |
|------|------------------|--------------------------------------|--------------|------------------------------|
| **Presentación** (Blade) | Pantalla de login (usuario/clave); menú que muestra solo lo permitido según rol | Formulario como `formSalidas.jpg` (Nº Doc, fecha, turno, tipo de movimiento + glosa, buscador, lista de ítems, total) con diseño *mobile first* y JS simple | Formulario como `formTraslados.jpg` (almacén/producto/cantidad origen y destino, fecha) + buscador modal por almacén y términos separados por `;` | Muestra el DUAL y las líneas generadas tras registrar, para cotejar con el legacy |
| **Control** (middleware + controladores) | `auth` + middleware `rol:ADMIN,ALMACEN`: ADMIN accede a todo; ALMACEN solo a ajuste de stock, traslados, entradas/salidas y almacenes; límite de intentos de login | `POST /movimientos`: valida entrada y delega en el servicio | `POST /traslados`: valida origen ≠ destino y cantidades | No arma registros; solo traduce errores de negocio a respuestas de validación |
| **Servicios** (`app/Services`, `app/Support`) | `CifradoLegacy::encripta()` y *UserProvider*: valida `encriptasimple2(clave) === trim(CLAVE)` contra `FBUSERSV4`; el rol sale de `CATEGORIA` | `RegistrarSalidaEntrada`: por ítem 2 líneas (contrapartida y producto con prefijo `Stock `), `TIPO_SESION = 3`, entrada = signos invertidos | `RegistrarTraslado`: 3 líneas (`TRASLADO A`, `TRASLADO DE`, `Dif. por traslado…`), `TIPO_SESION = 30`, `DUAL` = NOREG de la línea 1, valida stock suficiente | `LineasMovimiento` centraliza campos, signos, `DETALLE` ≤ 64 car. y la verificación de **suma de `MONTO` = 0** por `DUAL`; reutiliza el estilo de `AjustarStock` |
| **Acceso a datos** (conexión `firebird`) | Lectura de `FBUSERSV4` (solo lectura, sin bcrypt, sin tabla `users`) | Transacción única; `SELECT … WITH LOCK` sobre el producto; `GEN_ID(GENNROREG,1)` para `NOREG` y `DUAL` | Mismo mecanismo; bloquea origen y destino | Solo `INSERT` en `REGISTRO`; sin `FECHADETALLE`/`UNIDADPRODUCTO` (COMPUTED BY); rollback automático si falla |
| **Base Firebird** | Fuente única de usuarios y roles | Triggers `RECALCULO_*` mantienen `CANTIDAD`/`MONTO` (nunca se actualizan a mano) | Idem | Ambos sistemas escriben las mismas filas en el mismo formato, así los reportes gerenciales no se alteran |

## 6. ¿Responde la arquitectura actual del proyecto?

Veredicto: **la estructura por capas sí responde a a, b, c y d; el proyecto aún no las implementa y requiere ajustes puntuales.** Estado verificado en el repositorio:

| Elemento | Estado actual | Brecha / acción (queda pendiente para otros roles) |
|----------|---------------|-----------------------------------------------------|
| Capas Blade → Controladores → Servicios → Firebird | ✅ Presentes (`app/Http/Controllers`, `app/Services/Almacen/{AjustarStock,LineasMovimiento,RegistrarMovimiento}`, `app/Database/FirebirdConnection`) | Reutilizar este estilo para entradas/salidas y traslados |
| Transacción + rollback + `WITH LOCK` | ✅ `AjustarStock` ya lo hace con `FirebirdConnection` | Replicar en traslados |
| Login | ❌ `config/auth.php` usa el proveedor `eloquent` con `App\Models\User` (tabla `users` creada por migración, `password` con cast `hashed` = bcrypt) y `LoginController` autentica por `username` | Reemplazar por *UserProvider* legacy sobre `FBUSERSV4` + `CifradoLegacy`; retirar el modelo `User` y la migración de `users` |
| Roles | ❌ No existe middleware de rol; todas las rutas solo usan `auth` | Middleware `rol` y rutas agrupadas por rol |
| Entradas/salidas y traslados | 🟡 Existe `AlmacenController` / `RegistrarMovimiento` y la ruta `/almacen/nuevo`; faltan traslados y el contrato exacto del legacy | Ajustar a `salidas.xlsx` / `traslados.xlsx` |
| Valores de `config/inventario.php` | 🟡 `turno = -1` y contrapartida `5932`, mientras `PLAN_EXAMEN.md` indica `TURNO = 0` y contrapartida por tipo de movimiento (Merma = 593109) | Confirmar contra el Excel y la tabla de tipos de movimiento antes de programar |
| Buscador por almacén y `;` | 🟡 Existe `/almacen/productos` y `/ajuste-stock/productos` | Unificar con filtro de almacén y términos separados por `;` |
| Vistas responsivas | 🟡 Layout con `public/css/app.css` | Revisar mobile first en las nuevas vistas |
| Sin Node/Vite en producción | ✅ El layout carga `css/app.css` sin `@vite`; Vite/Tailwind quedan solo como dependencias de desarrollo en `package.json` | No ejecutar `npm` en el servidor |
| Valores por defecto de sesión/caché/cola | 🟡 `config/*.php` por defecto usan `database`; `.env.example` ya fija `file`/`file`/`sync` | Garantizar que el `.env` de producción los defina |

## 7. Optimizaciones para hosting barato

Objetivo: reducir CPU, memoria, accesos a disco y a la base por cada petición.

### 7.1 Comandos de despliegue

```bash
composer install --no-dev --optimize-autoloader --classmap-authoritative
php artisan optimize          # config:cache + route:cache + view:cache + event:cache
```

- `php artisan optimize` evita parsear archivos de configuración, rutas y plantillas Blade en cada petición. Tras cualquier cambio de `.env` o rutas hay que volver a ejecutarlo (`php artisan optimize:clear` para revertir).
- `--classmap-authoritative` evita buscar clases en disco.
- Todas las rutas deben ser de controlador (no *closures*) para que `route:cache` funcione.

### 7.2 PHP / servidor

- **OPcache activado** (`opcache.enable=1`, `opcache.memory_consumption=128`, `opcache.max_accelerated_files=10000`, `opcache.validate_timestamps=0` en producción y reiniciar/limpiar OPcache en cada despliegue). Es la mejora individual más importante para Laravel.
- Extensiones mínimas: `pdo_firebird`, `mbstring`, `bcmath`, `openssl`, `ctype`, `fileinfo`, `tokenizer`, `xml`; desactivar las que no se usan.
- Compresión gzip/brotli y caché de estáticos (`css/app.css`) por cabeceras en el servidor.
- `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning` (menos escritura en disco).
- Apuntar el *document root* a `public/`.

### 7.3 `.env` de producción

```dotenv
SESSION_DRIVER=file
SESSION_LIFETIME=120
CACHE_STORE=file
QUEUE_CONNECTION=sync
LOG_CHANNEL=single
```

- **Sesiones en archivo**: evita una consulta a la base por petición (el driver `database` obliga a crear la tabla `sessions` y a ir a Firebird en cada request; además no se deben crear tablas nuevas en el legacy).
- **Sin colas**: `sync`, sin *workers* ni cron de colas. No hay trabajo diferido: cada operación de almacén es corta y debe confirmarse en la misma petición.
- **Caché en archivo** (o `array`); no se usa Redis/Memcached.

### 7.4 Aplicación

- **Sin tabla `users`**: la autenticación lee `FBUSERSV4`; se elimina la migración de `users` (la única que existe en `database/migrations`) y el modelo `User`. No se corre `php artisan migrate` en producción porque no se debe alterar la base legacy.
- **Sin Node/Vite en producción**: CSS y JS servidos como archivos estáticos de `public/`; `node_modules` no se despliega. No se usa Livewire, React ni Vue (JS simple).
- **Consultas mínimas**: SQL directo con columnas explícitas (no `SELECT *`), paginación en listados, buscador con límite de filas (p. ej. 50) y consulta preparada; en login, una sola consulta por `NICK` (clave primaria).
- **Autoload y paquetes**: instalar sin `require-dev`; quitar paquetes no usados (*Pail*, *Sail*, *Tinker*, etc. solo en desarrollo).
- **Un usuario Firebird con permisos mínimos** y conexión persistente solo si el hosting lo tolera.
- **Operaciones cortas**: bloqueo `WITH LOCK` solo durante la transacción de la operación, para no retener el producto.
- **Límite de intentos de login** (`RateLimiter`) en archivo, sin costo adicional de base.
- **Cabeceras y vistas**: vistas Blade compiladas (`view:cache`), imágenes optimizadas, sin fuentes ni librerías externas pesadas (importa para datos móviles).

### 7.5 Resumen de ganancia esperada

| Medida | Qué evita |
|--------|-----------|
| `optimize` + `classmap-authoritative` | Leer/compilar configuración, rutas y vistas en cada petición |
| OPcache | Recompilar PHP en cada petición |
| Sesión/caché en archivo | Una o más consultas a Firebird por petición |
| Sin cola ni `users` | Tablas y procesos que el hosting no necesita |
| Sin Node/Vite | Build y dependencias en el servidor |
| Una sola app (sin Docker/microservicios) | Memoria y latencia de red entre servicios |

## 8. Riesgos y decisiones abiertas

- **Cifrado débil**: `cifrado.pas` es una sustitución simple; se usa por compatibilidad con el legacy. Mitigar con HTTPS, `RateLimiter`, no registrar claves en logs y no exponer `CLAVE`. Los caracteres fuera de la tabla del algoritmo quedan sin cambio.
- **Concurrencia con el sistema legacy**: ambos escriben en `REGISTRO`; por eso se usa `GEN_ID(GENNROREG,1)` y `WITH LOCK`, y nunca se modifica `CUENTAS.CANTIDAD`.
- **Stock negativo**: el legacy lo permite; el proyecto lo bloquea por configuración (`permitir_stock_negativo`). Confirmar con el cliente.
- **Valores a verificar contra los Excel** (turno, cuentas contrapartida por tipo de movimiento, `UNIDAD`, `IGV`) antes de implementar los servicios.

## 9. Tareas que quedan pendientes (otros roles)

| Rol | Pendiente |
|-----|-----------|
| Laravel | *UserProvider* legacy + `CifradoLegacy` + middleware `rol`; servicios `RegistrarSalidaEntrada` y `RegistrarTraslado`; endpoints de buscador y almacenes |
| Front | Vistas de entradas/salidas, traslados, buscador modal y menú por rol |
| Pruebas | Unit del cifrado y formato `DETALLE`; comparación con `salidas.xlsx`/`traslados.xlsx`; integración en `STORE_PRUEBAS.FDB` |
| BD | Consultas de `FBUSERSV4`, cuentas por tipo de movimiento y almacenes en `database/sql/` |
