# Skyzo · QR dinámicos y NFC

Imprime un QR (o graba un chip NFC) **una sola vez** y cambia a dónde lleva cuando quieras: un enlace, un archivo,
una tarjeta de presentación, un menú digital o una red Wi-Fi. Incluye un panel para administrar los códigos de varios
negocios, con estadísticas, cobranza, inventario, reportes mensuales y un asistente que contesta preguntas sobre los datos.

Hecho con **Laravel 13 + MySQL 8**, **Tailwind CSS v4** y el SDK oficial de **Claude** para las funciones con IA.

![Panel de administración: lista de códigos](docs/capturas/panel-codigos.png)

> Todas las capturas usan datos de ejemplo (negocios, teléfonos y lecturas ficticios).

## Contenido

- [Cómo funciona](#cómo-funciona)
- [Qué se puede hacer](#qué-se-puede-hacer)
- [Capturas](#capturas)
- [Tecnologías](#tecnologías)
- [Dónde está cada cosa](#dónde-está-cada-cosa)
- [Instalar en tu computadora](#instalar-en-tu-computadora)
- [Variables de `.env`](#variables-de-env)
- [Funciones con IA](#funciones-con-ia)
- [Asistente MCP](#asistente-mcp-consultas-con-tus-palabras)
- [Seguridad](#seguridad)
- [Pruebas](#pruebas)
- [Publicar en un servidor](#publicar-en-un-servidor)
- [Comandos](#comandos)
- [Equipo](#equipo)

**Documentación completa** en [`docs/`](docs/README.md): [arquitectura](docs/arquitectura.md), [base de datos](docs/base-de-datos.md),
[rutas y API](docs/api.md), [manual de uso](docs/manual-de-uso.md) y [presentación](docs/presentacion/Skyzo-presentacion.pptx).

## Cómo funciona

El QR no contiene el destino final: contiene un enlace corto a este servidor (`https://tu-dominio.com/r/abc123`).
Al escanearlo, el servidor busca lo que tenga guardado ese código **en ese momento** y lo abre. Por eso puedes cambiar
el contenido sin volver a imprimir.

```
 Teléfono ──escanea──▶ /r/abc123 ──▶ servidor Laravel ──▶ ¿qué tiene guardado «abc123»?
                                          │                   ├─ enlace     → redirige
                                          │                   ├─ archivo    → PDF / imagen
                                          │                   ├─ tarjeta    → página de contacto + vCard
                                          ▼                   ├─ menú       → menú digital
                                   cuenta la lectura          └─ Wi-Fi      → nombre y contraseña de la red
                                   (día, hora, dispositivo, QR o NFC)
```

El chip NFC guarda el mismo código con `/n/` (`…/n/abc123`): lleva al mismo destino y en las estadísticas se cuenta aparte.

## Qué se puede hacer

**Códigos**
- QR sueltos o **por lotes** (para imprimir muchos y asignarlos después).
- Contenido de **enlace**, **archivo** (PDF, PNG, JPG, WebP), **tarjeta digital**, **menú o catálogo** y **Wi-Fi**.
- Diseño del QR (colores y logo), descarga PNG/SVG, **hojas para imprimir en PDF** y grabado de chips NFC.
- **Placas** de 10 × 15 cm con tus propios diseños: el PDF sale con los QR puestos y listo para imprimir a tamaño real.

**Menú digital**
- Editor de secciones y platillos con fotos, precios, tamaños, etiquetas (picante, vegetariano, más vendido…),
  horarios por turno, promociones por día y platillos agotados.
- Importar y exportar el menú en **Excel**.
- **Cargar desde foto**: tomas una foto del menú impreso y la IA arma el borrador (ver [Funciones con IA](#funciones-con-ia)).
- **Escribir con IA**: junto a la descripción de cada platillo, un botón que la escribe (o la mejora) a partir del nombre.
- **Chat «¿Qué te recomiendo?»** en la página del menú: quien escanea le pregunta a la IA qué pedir y le recomienda
  solo platillos de ese menú, con sus precios (ver [Funciones con IA](#chat-qué-te-recomiendo-en-el-menú-público)).

**Negocios (clientes)**
- Cada negocio con sus códigos, contacto y **reporte mensual** (página y PDF con enlace firmado).
- **Acceso de clientes** en `/cliente`: cada negocio entra con su usuario y contraseña para editar sus propios
  códigos (solo lo que el administrador le permita) y ver sus estadísticas.

**Administración**
- **Estadísticas** por código: lecturas por día, hora, dispositivo, sistema y QR vs. NFC.
- **Cobranza**: planes mensuales o anuales, pagos con folio y recibo, recordatorios por WhatsApp y suspensión
  automática con días de gracia.
- **Inventario** de placas, chips NFC y stickers: entradas, entregas a clientes, merma y aviso de «hay que reponer».
- **Resumen** en el panel: clientes en riesgo (30 días sin lecturas), cobros próximos y vencidos, inventario bajo.
- **Registro de actividad**, **papelera** (30 días), **respaldos** semanales, **generador de enlaces de reseña**
  de Google Maps y mensajes de WhatsApp listos para enviar.
- **Asistente** dentro del panel: preguntas con tus palabras sobre inventario y reportes (con IA).

### Qué cuenta como lectura

No se cuentan las vistas previas de enlaces (WhatsApp, Telegram, Facebook…), los robots ni las visitas desde el navegador
donde tienes abierta la sesión del panel. Como mucho 1 por minuto por IP y código, y 30 por minuto por IP.
El servidor no conoce el país ni la ciudad de quien escanea, así que esas columnas quedan vacías; día, hora,
dispositivo, sistema y QR/NFC sí se guardan.

## Capturas

### Entrar al panel

Solo con usuario y contraseña. El sitio no envía correos.

![Inicio de sesión del panel](docs/capturas/login.png)

### Estadísticas de un código

![Estadísticas de los últimos 30 días](docs/capturas/panel-estadisticas.png)

### Editores de contenido

| Menú digital | Tarjeta de presentación |
|---|---|
| ![Editor del menú](docs/capturas/panel-editor-menu.png) | ![Editor de la tarjeta](docs/capturas/panel-editor-tarjeta.png) |

### Lo que ve quien escanea

| Menú | Tarjeta | Wi-Fi |
|---|---|---|
| <img src="docs/capturas/publico-menu.png" alt="Menú digital en el teléfono" width="260"> | <img src="docs/capturas/publico-tarjeta.png" alt="Tarjeta digital en el teléfono" width="260"> | <img src="docs/capturas/publico-wifi.png" alt="Red Wi-Fi en el teléfono" width="260"> |

### Escribir la descripción de un platillo con IA

![Botón «Escribir con IA» en el editor del menú](docs/capturas/panel-menu-describir.png)

### Chat «¿Qué te recomiendo?» del menú

| Botón en el menú | Respuesta de la IA |
|---|---|
| <img src="docs/capturas/publico-menu-chat.png" alt="Botón «¿Qué te recomiendo?» en el menú" width="260"> | <img src="docs/capturas/publico-menu-chat-respuesta.png" alt="El chat recomienda platillos vegetarianos del menú" width="260"> |

### Clientes y reporte mensual

![Clientes con sus lecturas](docs/capturas/panel-clientes.png)

![Reporte mensual del cliente](docs/capturas/reporte-mensual.png)

### Cobranza e inventario

![Planes de cobranza](docs/capturas/panel-cobranza.png)

![Inventario de material](docs/capturas/panel-inventario.png)

### Placas para imprimir

![Diseños de placas de 10 × 15 cm](docs/capturas/panel-placas.png)

### Acceso de clientes y Asistente

| Acceso de clientes (`/cliente`) | Asistente (sin llave configurada) |
|---|---|
| <img src="docs/capturas/cliente-entrar.png" alt="Inicio de sesión de clientes" width="300"> | ![Asistente del panel](docs/capturas/panel-asistente.png) |

## Tecnologías

| Parte | Tecnología |
|---|---|
| Servidor | PHP 8.3, Laravel 13 |
| Base de datos | MySQL 8 (`utf8mb4`) |
| Estilos | Tailwind CSS v4 (compilado a `public/app.css`) |
| Panel | HTML + JavaScript sin framework (`resources/qr/panel.html`) |
| IA | [`anthropic-ai/sdk`](https://github.com/anthropics/anthropic-sdk-php) (Claude) y [`laravel/mcp`](https://github.com/laravel/mcp) |
| PDF | jsPDF (hojas de QR, placas y recibos) |
| Pruebas | PHPUnit |

## Dónde está cada cosa

| Pieza | Para qué |
|---|---|
| `routes/web.php` | Todas las direcciones del sitio (menos `/mcp`) |
| `routes/ai.php`, `app/Mcp` | Asistente MCP: ruta `/mcp`, servidor y herramientas de solo consulta |
| `app/Http/Controllers` | Lecturas, acceso de clientes, inicio de sesión y API del panel |
| `app/Http/Middleware` | Sesión del panel (`AdminAuth`), protección general (`QrGuard`) y llave del MCP (`McpAuth`) |
| `app/Support` | Lógica: códigos, tarjeta, menú, Wi-Fi, cobranza, reportes, PDF, respaldos, límites, IA |
| `app/Views` | Páginas HTML (inicio de sesión, tarjeta, menú, Wi-Fi, reporte, cuenta del cliente) |
| `resources/qr/panel.html` | Panel de administración |
| `resources/qr/menu-editor.js`, `menu-excel.js` | Editor del menú e importación/exportación en Excel. Se juntan en `public/menu-editor.js` con `npm run build`: después de cambiarlos hay que correrlo |
| `resources/css/app.css` | Estilos con Tailwind CSS v4 (se compilan con `npm run build`) |
| `database/migrations` | Esquema de MySQL (`2026_11_26_000000_create_qr_tables.php`) |
| `storage/app/qr` | Archivos: PDF e imágenes de los QR, fotos de tarjetas y menús, diseños de placas, respaldos |
| `tests` | Pruebas automáticas (PHPUnit) |

## Instalar en tu computadora

Requisitos: PHP 8.3+ (con `pdo_mysql`, `intl`, `bcmath`, `gd`, `zip`), Composer, MySQL 8 y Node 18+ (solo para recompilar el CSS).

```bash
git clone https://github.com/GaelSaldivar/proyecto-nfc.git
cd proyecto-nfc
composer install
cp .env.example .env          # y llénalo (ver abajo)
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE qr_dinamicos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate
php -d upload_max_filesize=25M -d post_max_size=26M -S 127.0.0.1:8000 -t public scripts/server.php
```

Abre `http://127.0.0.1:8000` y entra con el usuario y la contraseña que pusiste en `.env`.
En tu computadora pon `QR_LOCAL=true` (permite entrar por `http://127.0.0.1`).

## Variables de `.env`

| Variable | Para qué |
|---|---|
| `QR_BASE_URL` | Lo que va dentro de cada QR (tu dominio). No lo cambies después de imprimir. |
| `ADMIN_USER`, `ADMIN_PASSWORD` | Usuario y contraseña del panel. Son la única llave: usa una contraseña larga (16 caracteres o más). Cambiar la contraseña cierra todas las sesiones. |
| `QR_SESSION_SECRET` | Firma las sesiones y los enlaces de reporte y cifra las contraseñas de los clientes. Genéralo una vez con `php -r "echo bin2hex(random_bytes(32));"`. |
| `QR_LOCAL` | `true` solo en tu computadora. |
| `TRUSTED_PROXIES` | Solo si hay un proxy o balanceador delante del servidor (su IP). |
| `ANTHROPIC_API_KEY` | Llave de Claude para el Asistente, «Cargar desde foto», «Escribir con IA» y el chat del menú. Vacía, esas funciones quedan apagadas y lo demás funciona igual. |
| `ASSISTANT_MODEL`, `MENU_PHOTO_MODEL`, `MENU_DESCRIBE_MODEL`, `MENU_CHAT_MODEL` | Modelo de Claude de cada función (por omisión `claude-opus-5-5`). |
| `MENU_PHOTO_DAILY` | Cuántas lecturas de «Cargar desde foto» se permiten al día (por omisión 10). |
| `MENU_DESCRIBE_DAILY` | Cuántas descripciones con «Escribir con IA» se permiten al día por código (por omisión 100). |
| `MENU_CHAT_DAILY` | Cuántas preguntas contesta el chat de **cada** menú al día, sumando a todos los comensales (por omisión 200). |
| `MCP_SECRET` | Llave del servidor MCP (mínimo 32 caracteres). Vacía, el MCP está apagado. |

Si cambias `QR_SESSION_SECRET` después, hay que generar contraseñas nuevas para los clientes desde el panel y volver
a mandar los enlaces de reporte. Si se te olvida la contraseña del panel, cámbiala en el `.env` del servidor.

**Nunca subas el archivo `.env` al repositorio**: ya está en `.gitignore`.

## Funciones con IA

### Qué IA usa la página

Todas las funciones con IA usan **Claude Opus 5.5** (`claude-opus-5-5`), el modelo de lenguaje de
[Anthropic](https://www.anthropic.com). El servidor lo llama con el SDK oficial para PHP
([`anthropic-ai/sdk`](https://github.com/anthropics/anthropic-sdk-php)) y una sola llave, `ANTHROPIC_API_KEY`, que
se crea en [console.anthropic.com](https://console.anthropic.com) → Settings → API Keys.

- **Lo llama solo el servidor**: la llave nunca llega al navegador; el panel, la cuenta del cliente y el menú público
  le piden la respuesta a este sitio y el sitio habla con Claude.
- **Sin llave, la IA queda apagada**: las funciones avisan que están apagadas (o, en el menú público, el botón no
  aparece) y el resto del sistema funciona igual.
- **Se cobra por uso** en la cuenta de esa llave, según los tokens (pedazos de texto) que entran y salen. Precio de
  Claude Opus 5.5: **US\$4 por millón de tokens de entrada y US\$20 por millón de salida**.
- **Modelo de respaldo**: si Claude Opus 5.5 rechaza una petición por sus filtros de seguridad, la API de Anthropic
  puede reintentarla con otro modelo de respaldo que ella elige (`fallbacks: 'default'`).
- **Nunca ve** contraseñas, sesiones ni datos bancarios de las tarjetas digitales.

| Función | Dónde se usa | Qué se le manda a Claude | Variable del modelo | Costo aproximado por uso |
|---|---|---|---|---|
| [Cargar desde foto](#cargar-desde-foto-menú) | Editor del menú (panel y cliente) | Las fotos del menú impreso (sin datos ocultos de ubicación o cámara) | `MENU_PHOTO_MODEL` | ≈ US\$0.02 por menú de una hoja |
| [Escribir con IA](#escribir-con-ia-descripción-de-un-platillo) | Editor del menú (panel y cliente) | Nombre del platillo, su sección, el nombre del negocio y la descripción actual | `MENU_DESCRIBE_MODEL` | ≈ US\$0.002 por descripción |
| [Asistente](#asistente-dentro-del-panel) | Panel del administrador | La pregunta y lo que contestan las herramientas de consulta del MCP | `ASSISTANT_MODEL` | Varía según cuántas herramientas consulte |
| [Chat «¿Qué te recomiendo?»](#chat-qué-te-recomiendo-en-el-menú-público) | Menú público (quien escanea) | La conversación y el menú de ese código | `MENU_CHAT_MODEL` | ≈ US\$0.01 por pregunta (menú de 15 platillos) |

Cada variable de modelo vale `claude-opus-5-5` si se deja vacía; se puede poner otro modelo de Claude en el `.env`
para una función en particular. Los costos salen de pruebas reales con menús de ejemplo: crecen con el tamaño del
menú y la longitud de la conversación. «Cargar desde foto» y «Escribir con IA» quedan en el Registro de actividad
con los tokens que gastaron; el Asistente deja ahí cada herramienta que consulta. El chat del menú no se registra
(lo usa el público); su gasto se ve en la consola de Anthropic.

### Cargar desde foto (menú)

En el editor del menú (panel o cuenta del cliente) tocas **«Cargar desde foto»** y subes hasta 5 fotos del menú impreso.
La IA lee secciones, platillos, descripciones, precios, tamaños y etiquetas y arma un **borrador**: no guarda nada hasta
que lo revisas y tocas «Guardar menú». Nunca inventa precios (si no se lee, queda vacío y lo avisa).

- Solo se mandan las imágenes y las instrucciones; ningún dato del cliente ni del código.
- Límites: 3 lecturas por minuto por código y `MENU_PHOTO_DAILY` al día. Cada lectura queda en el Registro de actividad
  con las fotos, los platillos leídos y los tokens usados.
- Código: `app/Support/MenuFromPhoto.php` y `MenuDraft.php`; rutas `POST /api/qrs/{código}/menu/from-photo` (panel)
  y `POST /editar/{código}/menu/from-photo` (cliente).

### Escribir con IA (descripción de un platillo)

En el editor del menú (panel o cuenta del cliente), al abrir un platillo aparece el botón **«Escribir con IA»** junto a
la descripción («Mejorar con IA» si ya tiene una). Con solo el nombre («Huevos rancheros») propone una frase corta y
antojable con los ingredientes típicos de ese platillo; si ya había descripción, la mejora sin agregarle ingredientes.
En catálogos describe el producto o servicio.

- **No guarda nada**: el texto aparece en el campo y se publica al tocar «Guardar menú». Conviene revisarlo: la IA
  supone los ingredientes típicos y puede que tu receta sea distinta.
- Solo se manda el nombre del platillo, su sección, el nombre del negocio y la descripción que ya tenía.
- Sin precios, emojis, exageraciones («el mejor») ni promesas de salud o alérgenos; como máximo 180 caracteres.
- Límites: 12 por minuto por código y `MENU_DESCRIBE_DAILY` al día. Cada una queda en el Registro de actividad
  («Descripción con IA») con los tokens usados (≈300 de entrada y ≈50 de salida; tarda unos 5 a 8 segundos).
- Código: `app/Support/MenuDescribe.php`; rutas `POST /api/qrs/{código}/menu/describe` (panel) y
  `POST /editar/{código}/menu/describe` (cliente, con permiso de menú).

### Asistente dentro del panel

La sección **Asistente** es un chat: escribes la pregunta («¿cuántos chips NFC me quedan?», «mándame el reporte de
octubre de Café La Esquina») y contesta ahí mismo usando las herramientas del MCP (solo consultas). Por dentro, el
servidor le pasa la pregunta a Claude, ejecuta las herramientas que pida y le devuelve los resultados
(`app/Support/Assistant.php`, `app/Mcp/ToolRunner.php`, ruta `POST /api/assistant`, solo con sesión del panel).

La conversación vive solo en la pestaña del navegador (no se guarda); cada herramienta que usa queda en el Registro de
actividad como «Asistente · …». Límite: 20 preguntas por minuto.

### Chat «¿Qué te recomiendo?» en el menú público

Quien escanea el QR de un menú ve un botón flotante **«¿Qué te recomiendo?»** («¿Te ayudo a elegir?» en catálogos).
Abre un chat donde pregunta con sus palabras («algo ligero», «soy vegetariano», «¿qué es lo más pedido?») o toca una
de las sugerencias, y la IA le recomienda de 1 a 3 platillos **de ese menú**, con su nombre y precio exactos.

- **Solo conoce el menú**: el servidor le manda a Claude el menú del código (secciones, platillos, precios, tamaños,
  etiquetas, promociones de hoy y horario) y nada más. No tiene herramientas ni ve datos del cliente, contraseñas,
  lecturas ni otros códigos.
- **No inventa**: no recomienda platillos **agotados** ni secciones que no se sirven a esa hora; si preguntan por
  alergias, pide confirmarlo con el mesero; si preguntan algo que no es del menú, lo declina con amabilidad.
- **No toma pedidos**: solo recomienda; el pedido se hace con el personal como siempre.
- **El dueño lo prende o apaga** en el editor del menú → *Apariencia* → «Chat de recomendaciones con IA»
  (encendido por omisión). Sin llave, sin platillos o apagado, el botón no aparece.
- La conversación vive solo en el teléfono del comensal (no se guarda) y la respuesta se muestra como texto plano.
- **Límites**: 8 preguntas por minuto por comensal y código, y `MENU_CHAT_DAILY` preguntas al día por menú; al llegar
  al tope le pide al comensal que pregunte al personal. Cada pregunta gasta pocos tokens (≈1 000 de entrada y
  ≈300 de salida con un menú de 15 platillos).
- Código: `app/Support/MenuChat.php` (reglas y contexto), `app/Views/MenuPage.php` (botón y ventana) y la ruta pública
  `POST /chat/{código}` (`PublicController::menuChat`). Solo acepta peticiones desde la misma página (`Origin`).

## Asistente MCP (consultas con tus palabras)

Un servidor [MCP](https://modelcontextprotocol.io) en `/mcp` para preguntarle al sistema desde un asistente
(Claude u otro cliente MCP) sin abrir el panel. Está hecho con el paquete oficial `laravel/mcp`.

**Reglas:** solo consulta (ninguna herramienta crea, cambia ni borra nada) y nunca devuelve contraseñas,
sesiones ni los datos bancarios de las tarjetas digitales. Cada herramienta que se usa queda en el Registro de
actividad del panel.

### Encenderlo

1. Genera una llave larga: `php -r "echo bin2hex(random_bytes(32));"`
2. Ponla en `.env` como `MCP_SECRET=` (mínimo 32 caracteres, distinta de `ADMIN_PASSWORD` y de `QR_SESSION_SECRET`).
3. `php artisan config:clear`

La llave se manda en cada petición como `Authorization: Bearer <llave>`. Fuera de tu computadora el MCP solo
funciona por https. Diez llaves equivocadas desde la misma conexión la bloquean 15 minutos, y hay un límite de
60 consultas por minuto.

### Conectarlo

- **Claude Code**: `claude mcp add --transport http qr-dinamicos https://tu-dominio.com/mcp --header "Authorization: Bearer <llave>"`
- **Otros clientes MCP**: transporte HTTP («Streamable HTTP») a `https://tu-dominio.com/mcp` con el mismo encabezado.
- **Probarlo en tu computadora**: con el sitio corriendo, `php artisan mcp:inspector mcp` abre el inspector de MCP.

La llave es como una contraseña: guárdala en un gestor de contraseñas, nunca en el repositorio ni en un issue.

### Herramientas

| Herramienta | Qué contesta |
|---|---|
| `resumen_negocio` | Totales de todo el panel: códigos por tipo, activos y pausados, clientes, escaneos, cobranza e inventario |
| `clientes` | Lista o busca clientes con su contacto, cuántos códigos tienen y sus escaneos de los últimos 30 días |
| `codigos` | Lista o busca códigos: nombre, tipo, si está activo o pausado, cliente y escaneos |
| `escaneos` | Estadísticas de escaneos en un periodo: total, por día, por hora, códigos más escaneados, dispositivo y QR vs. NFC |
| `cobranza` | Planes de cobro con cliente, monto, próximo pago y estado (al corriente, por vencer, vencido, suspendido) |
| `actividad` | Los movimientos más recientes del Registro de actividad (quién, qué y cuándo) |
| `enlace_reporte_cliente` | Enlace firmado del reporte mensual de un cliente (página y PDF). Entiende «octubre», «el mes pasado», «2026-10»… |
| `inventario` | Existencia de placas, chips NFC y material, su mínimo y qué hay que reponer |

### Agregar una herramienta

1. Crea la clase en `app/Mcp/Tools` (`php artisan make:mcp-tool NombreTool`). Ponle `#[Name]`, `#[Description]`
   en español (el asistente la lee para decidir cuándo usarla), `#[IsReadOnly]` e `#[IsIdempotent]`.
2. Reutiliza la lógica de `app/Support` (por ejemplo `Tasks::plansWithInfo()`, `Inventory::items()`).
3. Devuelve solo lo necesario: nunca `portal_pw`, `edit_pw`, sesiones ni `bankCard`, `bankClabe`, `bankAccount`, `bankHolder`.
4. Agrégala a `$tools` en `app/Mcp/Servers/QrServer.php` y a la tabla de arriba. En cuanto está ahí, también la usa
   el Asistente del panel.
5. Pruébala en `tests/Feature/McpTest.php` con `QrServer::tool(TuTool::class, [...])`.

## Seguridad

- Panel con usuario + contraseña; 5 intentos fallidos bloquean esa conexión 15 minutos. Sesiones en la base
  (solo se guarda el hash), 14 días como máximo y se cierran tras 7 días sin uso; se pueden cerrar desde «Sesiones activas».
- Límites por minuto en inicio de sesión, subidas, fotos, cambios, MCP, Asistente, lecturas y descripciones con IA y chat del menú.
- CSP estricta con nonce, cookies `__Host-` HttpOnly + Secure + SameSite=Lax, CSRF por `Origin`, la API del panel
  solo acepta JSON (salvo las subidas de archivos), archivos revisados por su contenido real (máx. 20 MB) y servidos aislados.
- Contraseñas de clientes cifradas (AES-GCM) o con hash (PBKDF2); ninguna queda legible en la base.
- Las herramientas con IA solo consultan; nunca ven contraseñas ni datos bancarios.

## Pruebas

```bash
php artisan test
```

Hay pruebas del inicio de sesión, el MCP, el Asistente, «Cargar desde foto» y «Escribir con IA» (panel y cuenta del cliente),
el chat «¿Qué te recomiendo?» del menú y la limpieza de borradores del menú. La IA se sustituye por respuestas fijas, así que no gastan tokens ni necesitan llave.

## Publicar en un servidor

- Apunta el sitio a la carpeta `public/` (Apache con `.htaccess` o Nginx con `try_files $uri /index.php?$query_string`).
- Con https (Let's Encrypt o el certificado de tu hosting). Sin https el panel no funciona: las cookies son `Secure`.
- En `php.ini`: `upload_max_filesize = 25M` y `post_max_size = 26M` (los archivos de los QR pesan hasta 20 MB).
- `storage/` y `bootstrap/cache/` con permiso de escritura para el servidor web. Respalda también `storage/app/qr`.
- Tarea programada, cada minuto: `* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1`
  (en Windows: el Programador de tareas ejecutando `php artisan schedule:run` cada minuto). Así corre la tarea diaria
  de las 3:00 (hora de Torreón): papelera, limpieza y respaldo semanal.
- `php artisan config:cache && php artisan route:cache` después de cada cambio.

## Comandos

```bash
php artisan qr:daily            # tarea diaria ahora (papelera, limpieza, respaldo semanal)
php artisan qr:import-backup f  # restaura un respaldo .json.gz descargado desde «Respaldos»
npm install && npm run build    # recompila public/app.css y copia librerías y fuentes a public/
php artisan test                # corre las pruebas
```

## Equipo

| Equipo | Integrantes | Trabajo |
|---|---|---|
| MCP | Gael, Elias, Aziel, Abraham | Servidor MCP, herramientas de consulta y Asistente del panel |
| Menú | Wilbert, Kevin, Mario, Nico | Menú digital, editor y «Cargar desde foto» |

El trabajo se organiza con issues y pull requests en este repositorio.
