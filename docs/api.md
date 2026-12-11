# Rutas y API

Todas las rutas están en `routes/web.php` (menos `/mcp`, en `routes/ai.php`). Todas pasan por `QrGuard`.

- `{code}` = `[A-Za-z0-9_-]{1,40}` · `{id}` = `[a-z0-9]{6,20}`
- La API del panel responde JSON. Sin sesión, `/api/…` responde **401** («Sesión caducada») y lo demás redirige a `/login`.
- Toda petición que cambia algo (POST, PUT, PATCH, DELETE) debe traer `Origin` del mismo sitio: no se puede llamar
  desde otro dominio ni desde herramientas sin ese encabezado (salvo con `QR_LOCAL=true`).

## 1. Públicas

| Método | Ruta | Controlador | Qué hace |
|---|---|---|---|
| GET | `/r/{code}` | `PublicController@scan` | Lectura desde QR: abre el contenido y cuenta la lectura |
| GET | `/n/{code}` | `PublicController@scan` | Igual, desde chip NFC (se cuenta como `nfc`) |
| GET | `/m/{code}/{photo}` | `menuPhoto` | Foto de un platillo del menú (id aleatorio de 16 caracteres) |
| GET | `/v/{code}.vcf` | `vcard` | Contacto de la tarjeta digital (vCard) |
| GET | `/p/{code}/{photo}` | `cardImage` | Foto o portada de la tarjeta |
| GET | `/f/{code}/{name?}` | `file` | Archivo del código (imágenes en documento aislado, PDF en el visor) |
| GET | `/reporte/{c\|k}/{id}/{YYYY-MM}/{firma}[.pdf]` | `report` | Reporte mensual firmado de un código (`c`) o de un cliente (`k`) |
| POST | `/chat/{code}` | `menuChat` | Chat «¿Qué te recomiendo?» del menú (IA). Recibe `{"messages":[{"role":"user","content":"…"}]}` (máx. 12 mensajes de 1000 caracteres) y devuelve `{"reply":"…"}`. Solo desde la misma página (`Origin`); 404 si el código no es un menú activo, 503 si el chat está apagado, 429 al pasar el límite por minuto o el diario |
| GET | `/robots.txt`, `/.well-known/security.txt` | | No indexar; contacto de seguridad |

## 2. Acceso de clientes

| Método | Ruta | Qué hace |
|---|---|---|
| GET / POST | `/cliente` | Formulario e inicio de sesión del negocio |
| ANY | `/cliente/salir` | Cerrar sesión |
| POST | `/cliente/contrasena` | Cambiar su contraseña (si el administrador lo permite) |
| ANY | `/editar/{code}/{acción}` | Editar uno de sus códigos según `perms` |

Acciones de `/editar/{code}/…`: `enlace`, `archivo`, `tarjeta`, `wifi`, `menu` (PUT), `menu/disponible` (PATCH),
`menu/photo` (POST), `menu/from-photo` (POST, IA), `menu/describe` (POST JSON, IA).

## 3. Sesión del administrador

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/login` | Formulario |
| POST | `/login` | Usuario + contraseña de `.env`. 5 fallos bloquean la conexión 15 min |
| ANY | `/logout` | Cierra la sesión |

## 4. Panel (requiere sesión, `AdminAuth`)

### General

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/` | Panel (`resources/qr/panel.html`) |
| GET | `/api/config` | Configuración que necesita el panel (URL base, funciones encendidas) |
| GET | `/api/summary` | Resumen: clientes en riesgo, cobros próximos y vencidos, inventario bajo |
| GET | `/api/activity` | Registro de actividad (filtro `actor` = `admin`, `cliente`, `sistema`, `mcp`) |
| GET / POST | `/api/sessions`, `/api/sessions/revoke` | Sesiones activas y cerrar una |
| POST | `/api/maps/review-link` | Genera enlace de reseña de Google Maps |
| POST | `/api/assistant` | Pregunta al Asistente (IA). 20 por minuto |

### Códigos

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/api/qrs` | Lista de códigos |
| POST | `/api/qrs` | Crear código |
| PATCH | `/api/qrs/{code}` | Cambiar nombre, destino, diseño, activo, permisos… |
| DELETE | `/api/qrs/{code}` | Mandar a la papelera |
| POST | `/api/delete-qrs` | Borrar varios |
| GET | `/api/qrs/{code}/stats` | Estadísticas: por día, hora, dispositivo, sistema, QR vs. NFC |
| POST | `/api/qrs/{code}/file` | Subir archivo (máx. 20 MB, revisado por contenido) |
| PUT | `/api/qrs/{code}/card` | Guardar tarjeta digital |
| POST / DELETE | `/api/qrs/{code}/card/{photo\|cover}` | Foto o portada de la tarjeta |
| GET / PUT | `/api/qrs/{code}/menu` | Leer / guardar menú |
| PATCH | `/api/qrs/{code}/menu/available` | Marcar platillos agotados |
| POST | `/api/qrs/{code}/menu/photo` | Foto de un platillo |
| POST | `/api/qrs/{code}/menu/from-photo` | «Cargar desde foto» (IA): devuelve borrador |
| POST | `/api/qrs/{code}/menu/describe` | «Escribir con IA»: recibe `{name, section?, business?, description?, mode?}` y devuelve `{description}`. No guarda nada |
| PUT | `/api/qrs/{code}/wifi` | Guardar red Wi-Fi |

### Lotes, papelera y placas

| Método | Ruta | Qué hace |
|---|---|---|
| POST | `/api/batches` | Crear lote de códigos |
| DELETE | `/api/batches/{batch}` | Borrar lote |
| GET | `/api/trash` | Papelera |
| POST | `/api/trash/restore`, `/api/trash/purge` | Restaurar o borrar definitivamente |
| GET / POST | `/api/designs` | Diseños de placa |
| GET | `/api/designs/{id}/image` | Imagen del diseño |
| PATCH / DELETE | `/api/designs/{id}` | Editar / borrar diseño |

### Clientes, cobranza e inventario

| Método | Ruta | Qué hace |
|---|---|---|
| GET / POST | `/api/clients` | Lista / alta de clientes |
| PATCH / DELETE | `/api/clients/{id}` | Editar (incluye acceso `/cliente` y contraseña nueva) / borrar |
| POST | `/api/assign-client` | Asignar códigos a un cliente |
| GET | `/api/report-link` | Enlace firmado del reporte mensual |
| GET / POST | `/api/plans` | Planes de cobro |
| PATCH / DELETE | `/api/plans/{id}` | Editar / borrar plan |
| POST | `/api/plans/{id}/pay` | Registrar pago (genera folio y adelanta `next_due`) |
| GET | `/api/payments` | Historial de pagos |
| DELETE | `/api/payments/{id}` | Borrar pago |
| GET / POST | `/api/inventory` | Artículos de inventario |
| PATCH / DELETE | `/api/inventory/{id}` | Editar / borrar artículo |
| POST | `/api/inventory/{id}/move` | Movimiento: entrada, entrega, merma o ajuste |

### Respaldos

| Método | Ruta | Qué hace |
|---|---|---|
| GET / POST | `/api/backups` | Lista / crear respaldo ahora |
| GET | `/api/backups/{id}/download` | Descargar `.json.gz` |
| DELETE | `/api/backups/{id}` | Borrar respaldo |

## 5. MCP

| Método | Ruta | Autenticación |
|---|---|---|
| POST | `/mcp` | `Authorization: Bearer <MCP_SECRET>` (https, 60/min, bloqueo tras 10 fallos) |

Herramientas (solo lectura): `enlace_reporte_cliente` e `inventario`. Ver [README › Asistente MCP](../README.md#asistente-mcp-consultas-con-tus-palabras).

## Códigos de respuesta comunes

| Código | Cuándo |
|---|---|
| 400 | Datos inválidos (el JSON trae `error` con el mensaje en español) |
| 401 | Sin sesión o sesión caducada |
| 403 | Origen distinto (CSRF) o permiso del cliente insuficiente |
| 404 | Código o recurso inexistente |
| 409 | Conflicto: código o usuario de cliente ya en uso, o borrar un pago que no es el último del plan |
| 413 / 415 | Archivo demasiado grande / tipo no permitido |
| 429 | Límite por minuto o bloqueo por intentos (o tope diario de una función con IA) |
| 502 / 503 | La IA no contestó / la función con IA está apagada (sin `ANTHROPIC_API_KEY` o desactivada) |
