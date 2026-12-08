# Arquitectura

Skyzo es una sola aplicación **Laravel 13** (PHP 8.3) con **MySQL 8**. No usa Eloquent ni las vistas Blade: la lógica
vive en clases estáticas de `app/Support`, las páginas públicas se generan en `app/Views` y el panel es un único
archivo HTML + JavaScript (`resources/qr/panel.html`) que habla con una API JSON.

## Vista general

```mermaid
flowchart LR
    subgraph Usuarios
        T[Teléfono<br/>escanea QR o NFC]
        A[Administrador<br/>panel web]
        C[Cliente<br/>/cliente]
        M[Asistente MCP<br/>Claude Code u otro]
    end

    subgraph Laravel["Servidor Laravel"]
        G[QrGuard<br/>https · CSRF por Origin · límites · encabezados]
        PUB[PublicController]
        POR[PortalController]
        AUTH[AuthController]
        API[Controladores Api/*]
        AA[AdminAuth]
        MA[McpAuth]
        MCP[QrServer + Tools]
        SUP[app/Support<br/>lógica de negocio]
        VIEWS[app/Views<br/>HTML de páginas]
    end

    DB[(MySQL 8)]
    FS[(storage/app/qr<br/>archivos y respaldos)]
    CL[[API de Claude]]

    T --> G --> PUB
    C --> G --> POR
    A --> G --> AUTH
    A --> G --> AA --> API
    M --> MA --> MCP
    PUB & POR & API & MCP --> SUP
    PUB & POR --> VIEWS
    SUP --> DB
    SUP --> FS
    SUP -- Asistente y Cargar desde foto --> CL
```

## Capas

| Capa | Carpeta | Responsabilidad |
|---|---|---|
| Rutas | `routes/web.php`, `routes/ai.php`, `routes/console.php` | Direcciones del sitio, ruta `/mcp` y tarea programada |
| Middleware | `app/Http/Middleware` | `QrGuard` (todo el sitio), `AdminAuth` (panel), `McpAuth` (MCP) |
| Controladores | `app/Http/Controllers` | Reciben la petición, validan y llaman a `app/Support` |
| Lógica | `app/Support` | Códigos, contenido, cobranza, inventario, reportes, seguridad, IA |
| Vistas | `app/Views` | Generan el HTML de tarjeta, menú, Wi-Fi, reporte e inicio de sesión |
| Panel | `resources/qr/panel.html`, `menu-editor.js`, `menu-excel.js` | Interfaz del administrador (SPA sin framework) |
| MCP | `app/Mcp` | Servidor MCP y herramientas de solo consulta |
| Datos | `database/migrations` + `storage/app/qr` | Tablas MySQL y archivos subidos |

## Flujo de una lectura

```mermaid
sequenceDiagram
    participant Tel as Teléfono
    participant G as QrGuard
    participant P as PublicController::scan
    participant Q as Support\Qr
    participant B as Support\Billing
    participant DB as MySQL

    Tel->>G: GET /r/abc123  (o /n/abc123 desde NFC)
    G->>P: https ok, encabezados de seguridad
    P->>Q: busca el código
    Q->>DB: SELECT qrs + plan
    P->>B: ¿plan suspendido?
    alt suspendido o inactivo
        P-->>Tel: página «Servicio suspendido»
    else activo
        P-->>Tel: redirige (url) · archivo · tarjeta · menú · Wi-Fi
        P->>DB: al terminar la respuesta: guarda lectura (día, hora, dispositivo, SO, qr|nfc)
    end
```

La lectura se guarda en `app()->terminating(...)`, **después** de enviar la respuesta: el teléfono no espera a la base.
Antes de contarla se descartan robots, vistas previas de mensajería, la sesión del propio administrador y repeticiones
(máximo 1 por minuto por IP y código, 30 por minuto por IP).

## Middleware

| Middleware | Dónde aplica | Qué hace |
|---|---|---|
| `QrGuard` | Grupo `qr` (todo `routes/web.php`) | Exige https (salvo `QR_LOCAL`), CSRF por cabecera `Origin` + `Sec-Fetch-Site`, tamaño máximo del cuerpo, límites de subida y encabezados (CSP con nonce, HSTS, etc.) |
| `AdminAuth` | Grupo del panel | Exige cookie de sesión válida (`__Host-`), la API solo acepta JSON salvo subidas |
| `McpAuth` | `/mcp` | `Authorization: Bearer <MCP_SECRET>`, https, bloqueo tras 10 llaves erróneas, 60 consultas/min y registro de cada herramienta usada |

> El sitio **no** usa el grupo `web` de Laravel (sesiones, cookies cifradas, token CSRF): tiene cookies firmadas
> propias (`Support\Cookies`, `Support\AdminSession`) y CSRF por `Origin`. Ver `bootstrap/app.php`.

## Módulos de `app/Support`

| Clase | Responsabilidad |
|---|---|
| `Qr` | Alta, edición, lotes, borrado a papelera, estadísticas de cada código |
| `Card`, `Menu`, `MenuDraft`, `Wifi`, `Files`, `ImageMeta` | Contenido de cada tipo y validación de archivos por su contenido real |
| `MenuFromPhoto` | Envía hasta 5 fotos a Claude y convierte la respuesta en borrador de menú |
| `Billing` | Planes, periodos, estados (al corriente · por vencer · vencido · suspendido · pausado) |
| `Inventory` | Artículos, movimientos (entrada, entrega, merma, ajuste) y existencias mínimas |
| `Report`, `Pdf` | Reporte mensual por cliente y su PDF con enlace firmado |
| `Tasks` | Tarea diaria (papelera, limpieza, respaldo semanal) y resumen semanal del panel |
| `Backup`, `Importer` | Respaldos `.json.gz` por partes y restauración (`qr:import-backup`) |
| `Activity` | Registro de actividad (quién, qué, cuándo, desde dónde) |
| `AdminSession`, `Cookies`, `Crypto`, `Limits` | Sesiones, cookies, firmas, cifrado de contraseñas y límites de intentos |
| `Assistant` | Chat del panel: manda la pregunta a Claude y ejecuta las herramientas MCP que pida |
| `Maps` | Generador de enlaces de reseña de Google Maps |
| `Respond`, `Util` | Respuestas JSON/HTML comunes y utilidades (fechas en hora de Torreón, números) |

## Inteligencia artificial

Ambas funciones usan el SDK oficial `anthropic-ai/sdk` con `ANTHROPIC_API_KEY`. Sin llave quedan apagadas y el resto
funciona igual.

```mermaid
flowchart LR
    U[Administrador] -- pregunta --> AS[Support\Assistant]
    AS -- mensajes + definición de herramientas --> CL[[Claude]]
    CL -- tool_use --> TR[Mcp\ToolRunner]
    TR --> T1[InventarioTool]
    TR --> T2[ReporteClienteTool]
    T1 & T2 -- resultado --> AS
    AS -- tool_result --> CL
    CL -- respuesta final --> U
```

- **Asistente** (`POST /api/assistant`): bucle de *tool use*. Reutiliza las mismas herramientas registradas en
  `QrServer`, así que una herramienta nueva sirve al MCP externo y al chat del panel a la vez.
- **Cargar desde foto** (`MenuFromPhoto`): una sola llamada con las imágenes; la respuesta se limpia en `MenuDraft`
  (nunca inventa precios) y se devuelve como borrador que el usuario revisa antes de guardar.

## Tarea programada

`routes/console.php` registra la tarea `qr-diaria` a las **3:00 (America/Monterrey)**. Requiere que el servidor ejecute
`php artisan schedule:run` cada minuto. Hace:

1. Vacía de la papelera lo que lleva más de 30 días.
2. Limpia bloqueos vencidos y registros viejos.
3. Hace el respaldo automático semanal.
4. Revisa que ninguna contraseña de cliente quede legible en la base.

## Decisiones de diseño

| Decisión | Motivo |
|---|---|
| El QR guarda un enlace corto al servidor, no el destino | Cambiar el contenido sin reimprimir |
| `/r/` para QR y `/n/` para NFC con el mismo código | Mismas reglas, estadísticas separadas |
| Fechas como texto ISO 8601 UTC y códigos en `ascii_bin` | Compatibilidad con la versión anterior; códigos distinguen mayúsculas |
| Sin Eloquent; consultas con el *query builder* | Esquema heredado sin modelos; lógica concentrada en `Support` |
| Panel en un solo HTML sin framework | Sin paso de compilación de JS; solo Tailwind se compila |
| Herramientas de IA de solo lectura | La IA nunca puede crear, cambiar ni borrar datos |
