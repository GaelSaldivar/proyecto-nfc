# QR dinámicos · Laravel + MySQL

Imprime un QR (o graba un chip NFC) una vez y cambia a dónde lleva cuando quieras.

**Cómo funciona:** el QR no contiene tu destino, contiene un enlace corto a este servidor (`https://tu-dominio.com/r/abc123`).
Al escanearlo, el servidor busca lo que tengas guardado en ese momento (un enlace, un archivo, una tarjeta, un menú o una
red Wi-Fi) y lo abre. El chip NFC guarda el mismo código con `/n/` (`…/n/abc123`): lleva al mismo destino y en las
estadísticas se cuenta aparte.

## Dónde está cada cosa

| Pieza | Para qué |
|---|---|
| `routes/web.php` | Todas las direcciones del sitio (menos `/mcp`) |
| `routes/ai.php`, `app/Mcp` | Asistente MCP: ruta `/mcp`, servidor y herramientas de solo consulta |
| `app/Http/Controllers` | Lecturas, acceso de clientes, inicio de sesión y API del panel |
| `app/Support` | Lógica: códigos, tarjeta, menú, Wi-Fi, cobranza, reportes, PDF, respaldos, límites |
| `app/Views` | Páginas HTML (inicio de sesión, tarjeta, menú, Wi-Fi, reporte, cuenta del cliente) |
| `resources/qr/panel.html` | Panel de administración |
| `resources/css/app.css` | Estilos con Tailwind CSS v4 (se compilan a `public/app.css` con `npm run build`) |
| MySQL | Datos · migración `database/migrations/2026_11_26_000000_create_qr_tables.php` |
| `storage/app/qr` | Archivos: PDF e imágenes de los QR, fotos de tarjetas y menús, diseños de placas, respaldos |

## Instalar

Requisitos: PHP 8.3+ (con `pdo_mysql`, `intl`, `bcmath`, `gd`, `zip`), Composer, MySQL 8 y Node 18+ (solo para recompilar el CSS).

```bash
composer install
cp .env.example .env          # y llénalo (ver abajo)
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE qr_dinamicos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate
php -d upload_max_filesize=25M -d post_max_size=26M -S 127.0.0.1:8000 -t public scripts/server.php
```

En tu computadora pon `QR_LOCAL=true` (permite entrar por `http://127.0.0.1`).

### Variables de `.env`

- `QR_BASE_URL`: lo que va dentro de cada QR (tu dominio). No lo cambies después de imprimir.
- `ADMIN_USER`, `ADMIN_PASSWORD`: usuario y contraseña del panel. Son la única llave: usa una contraseña larga
  (16 caracteres o más). Cambiar la contraseña cierra todas las sesiones abiertas.
- `QR_SESSION_SECRET`: firma las sesiones y los enlaces de reporte y cifra las contraseñas de los clientes.
  Genéralo una vez con `php -r "echo bin2hex(random_bytes(32));"`. Si lo cambias después, hay que generar contraseñas
  nuevas para los clientes desde el panel y volver a mandar los enlaces de reporte.
- `TRUSTED_PROXIES`: solo si hay un proxy o balanceador delante del servidor (su IP).

## Entrar al panel

Solo con usuario y contraseña (los de `ADMIN_USER` y `ADMIN_PASSWORD`). El sitio no envía correos.
Si se te olvida la contraseña, cámbiala en el `.env` del servidor.

## Qué puedes hacer

- **QR sueltos o por lotes**, con contenido de enlace, archivo (PDF, PNG, JPG, WebP), tarjeta digital, menú o catálogo y Wi-Fi.
- **Hojas para imprimir (PDF)**, placas de 10 × 15 cm con tus diseños, descarga PNG/SVG y grabado de chips NFC.
- **Clientes** con acceso propio en `/cliente` para editar sus códigos y ver sus estadísticas y reporte mensual.
- **Estadísticas** (días, horas, dispositivo, QR vs. NFC), **reporte mensual** con enlace firmado y PDF.
- **Cobranza** (planes, pagos con folio y recibo, suspensión con días de gracia), **inventario**, **papelera** (30 días),
  **registro de actividad**, **respaldos** semanales y **generador de enlaces de reseña** de Google Maps.
- **Resumen en el panel**: clientes en riesgo (30 días sin lecturas), cobros próximos, vencidos e inventario bajo.

### Qué cuenta como lectura

No se cuentan las vistas previas de enlaces (WhatsApp, Telegram, Facebook…), los robots ni las visitas desde el navegador
donde tienes abierta la sesión del panel. Como mucho 1 por minuto por IP y código, y 30 por minuto por IP.

## Seguridad

- Panel con usuario + contraseña; 5 intentos fallidos bloquean esa conexión 15 minutos. Sesiones en la base (solo se guarda el hash), 14 días como máximo
  y se cierran tras 7 días sin uso; se pueden cerrar desde «Sesiones activas».
- Bloqueos escalonados por intentos fallidos y límites por minuto (inicio de sesión, subidas, fotos, cambios).
- CSP estricta con nonce, cookies `__Host-` HttpOnly + Secure + SameSite=Lax, CSRF por `Origin`, archivos revisados
  por su contenido real (máx. 20 MB) y servidos aislados.
- Contraseñas de clientes cifradas (AES-GCM) o con hash (PBKDF2); ninguna queda legible en la base.

## Publicar en un servidor

- Apunta el sitio a la carpeta `public/` (Apache con `.htaccess` o Nginx con `try_files $uri /index.php?$query_string`).
- Con https (Let's Encrypt o el certificado de tu hosting). Sin https el panel no funciona: las cookies son `Secure`.
- En `php.ini`: `upload_max_filesize = 25M` y `post_max_size = 26M` (los archivos de los QR pesan hasta 20 MB).
- `storage/` y `bootstrap/cache/` con permiso de escritura para el servidor web. Respalda también `storage/app/qr`.
- Tarea programada, cada minuto: `* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1`
  (en Windows: el Programador de tareas ejecutando `php artisan schedule:run` cada minuto). Así corre la tarea diaria
  de las 3:00 (hora de Torreón): papelera, limpieza y respaldo semanal.
- `php artisan config:cache && php artisan route:cache` después de cada cambio.

## Asistente MCP (consultas con tus palabras)

Un servidor [MCP](https://modelcontextprotocol.io) en `/mcp` para preguntarle al sistema desde un asistente
(Claude u otro cliente MCP) sin abrir el panel: «mándame el enlace del reporte de octubre de Café Aroma»,
«¿cuántas placas y chips me quedan?». Está hecho con el paquete oficial `laravel/mcp`.

**Reglas:** solo consulta (ninguna herramienta crea, cambia ni borra nada) y nunca devuelve contraseñas,
sesiones ni los datos bancarios de las tarjetas digitales. Cada herramienta que usa el asistente queda en el
Registro de actividad del panel como «Asistente».

### Encenderlo

1. Genera una llave larga: `php -r "echo bin2hex(random_bytes(32));"`
2. Ponla en `.env` como `MCP_SECRET=` (mínimo 32 caracteres, distinta de `ADMIN_PASSWORD` y de `QR_SESSION_SECRET`).
   Vacía, el MCP está apagado y responde 503.
3. `php artisan config:clear`

La llave se manda en cada petición como `Authorization: Bearer <llave>`. Fuera de tu computadora el MCP solo
funciona por https. Diez llaves equivocadas desde la misma conexión la bloquean 15 minutos, y hay un límite de
60 consultas por minuto.

### Conectarlo

- **Claude Code** (desde cualquier carpeta):
  `claude mcp add --transport http qr-dinamicos https://tu-dominio.com/mcp --header "Authorization: Bearer <llave>"`
- **Otros clientes MCP**: transporte HTTP («Streamable HTTP») a `https://tu-dominio.com/mcp` con el mismo encabezado.
- **Probarlo en tu computadora**: con el sitio corriendo, `php artisan mcp:inspector mcp` abre el inspector de MCP
  (necesita Node); ahí agrega el encabezado `Authorization` con tu llave.

La llave es como una contraseña: guárdala en el gestor de contraseñas del equipo, nunca en el repositorio ni en un issue.

### Herramientas

| Herramienta | Qué contesta |
|---|---|
| `enlace_reporte_cliente` | Enlace firmado del reporte mensual de un cliente (página y PDF). Entiende «octubre», «el mes pasado», «2026-10»… |
| `inventario` | Existencia de placas, chips NFC y material, su mínimo y qué hay que reponer |

### Agregar una herramienta

1. Crea la clase en `app/Mcp/Tools` (`php artisan make:mcp-tool NombreTool` te da la base). Ponle `#[Name]`,
   `#[Description]` en español (el asistente la lee para decidir cuándo usarla), `#[IsReadOnly]` e `#[IsIdempotent]`.
2. Reutiliza la lógica de `app/Support` (por ejemplo `Tasks::plansWithInfo()`, `Tasks::weeklySummary()`,
   `Inventory::items()`) en lugar de escribir consultas nuevas.
3. Devuelve solo lo necesario: nunca `portal_pw`, `edit_pw`, sesiones ni `bankCard`, `bankClabe`, `bankAccount`, `bankHolder`.
4. Agrégala a `$tools` en `app/Mcp/Servers/QrServer.php` y a la tabla de arriba.
5. Pruébala en `tests/Feature/McpTest.php` con `QrServer::tool(TuTool::class, [...])` (ver las pruebas que ya hay).

En cuanto está en `$tools`, también la usa el Asistente del panel (abajo).

### Asistente dentro del panel

La sección **Asistente** del panel es un chat: escribes la pregunta y contesta ahí mismo, usando las mismas
herramientas del MCP (solo consultas). Por dentro, el servidor le pasa la pregunta a Claude con el SDK oficial
`anthropic-ai/sdk`, ejecuta las herramientas que Claude pida y le devuelve los resultados (`app/Support/Assistant.php`,
`app/Mcp/ToolRunner.php`, ruta `POST /api/assistant`, solo con sesión del panel).

1. Crea una llave en [console.anthropic.com](https://console.anthropic.com) → Settings → API Keys.
2. Ponla en `.env` como `ANTHROPIC_API_KEY=` (opcional: `ASSISTANT_MODEL=`, por omisión `claude-opus-5-5`) y recarga el panel.

Sin llave, la sección dice que el Asistente está apagado y el resto del panel funciona igual. La conversación vive
solo en la pestaña del navegador (no se guarda); cada herramienta que usa queda en el Registro de actividad como
«Asistente · …». Cada pregunta se cobra en tu cuenta de Claude según los tokens que use.

## Comandos

```bash
php artisan qr:daily            # tarea diaria ahora (papelera, limpieza, respaldo semanal)
php artisan qr:import-backup f  # restaura un respaldo .json.gz descargado desde «Respaldos»
npm install && npm run build    # recompila public/app.css y copia librerías y fuentes a public/
```

## Nota

El servidor no conoce el país ni la ciudad de quien escanea, así que esas columnas de las estadísticas quedan vacías.
Día, hora, dispositivo, sistema y QR/NFC sí se guardan.
