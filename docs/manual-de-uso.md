# Manual de uso

Guía paso a paso para el **administrador** (panel) y para los **clientes** (acceso en `/cliente`).
Las pantallas de referencia están en [`docs/capturas`](capturas/).

## Parte 1 · Administrador

### Entrar al panel

1. Abre el dominio del sitio (por ejemplo `https://tu-dominio.com`).
2. Escribe el usuario y la contraseña definidos en `.env` (`ADMIN_USER`, `ADMIN_PASSWORD`).
3. Cinco intentos fallidos bloquean esa conexión 15 minutos.

La sesión dura como máximo 14 días y se cierra sola tras 7 días sin uso. En **Sesiones activas** puedes cerrar las
de otros dispositivos.

### Crear un código

1. **Códigos → Nuevo código**.
2. Escribe un nombre (ej. «Menú · Taquería Los Compadres») y, si quieres, un código propio; si no, se genera uno.
3. Elige el contenido:

| Contenido | Qué ve quien escanea | Qué llenas |
|---|---|---|
| Enlace | Redirige a la dirección | URL |
| Archivo | PDF o imagen | Archivo PDF, PNG, JPG o WebP (máx. 20 MB) |
| Tarjeta | Página de contacto con botón para guardar el contacto | Nombre, puesto, teléfonos, redes, foto, portada |
| Menú | Menú digital con buscador y secciones | Editor de menú (ver abajo) |
| Wi-Fi | Nombre y contraseña de la red, listos para copiar | Red, contraseña y tipo de seguridad |

4. Personaliza colores y logo del QR y descárgalo en **PNG** o **SVG**.

> El contenido se puede cambiar cuando quieras: el QR impreso no cambia.

### Crear un lote e imprimir

1. **Lotes → Nuevo lote**: nombre y cantidad. Se crean códigos vacíos.
2. **Hoja para imprimir**: genera hojas en PDF con todos los QR del lote para imprimir.
3. Más tarde asignas contenido y cliente a cada código del lote.

### Placas de 10 × 15 cm

1. **Placas → Agregar diseño** (imagen de tu placa).
2. Coloca y ajusta el recuadro donde irá el QR.
3. Elige cuántas placas quieres de cada diseño y pulsa **Generar PDF**: los códigos se crean solos (como un lote nuevo) y el PDF sale a tamaño real, listo para imprimir.

### Grabar chips NFC

Desde un teléfono **Android con Chrome** (usa Web NFC):

1. Abre el código o el lote y toca **Grabar chip** (o **Grabar chips** en un lote).
2. Acerca el chip al teléfono. Se graba `https://tu-dominio.com/n/<código>`.
3. El chip lleva al mismo contenido que el QR; las lecturas se cuentan aparte como NFC.

### Menú digital

1. En un código de tipo **Menú**, abre el editor.
2. Crea secciones (Tacos, Bebidas…) y platillos con foto, descripción, precio, tamaños y etiquetas
   (picante, vegetariano, más vendido…).
3. Opcional: horarios por turno, promociones por día y platillos **agotados** (se cambian con un toque).
4. **Excel**: exporta el menú, edítalo en Excel y vuelve a importarlo.
5. **Cargar desde foto** (requiere `ANTHROPIC_API_KEY`): sube hasta 5 fotos del menú impreso. La IA arma un
   **borrador**; revísalo, corrige lo necesario y toca **Guardar menú**. Si no logra leer un precio lo deja vacío y te avisa.
6. **Escribir con IA** (requiere `ANTHROPIC_API_KEY`): abre un platillo, escribe su nombre y toca **Escribir con IA**
   junto a la descripción (o **Mejorar con IA** si ya tiene una). Revisa el texto, sobre todo los ingredientes, y toca
   **Guardar menú** para publicarlo.
7. **Chat «¿Qué te recomiendo?»** (requiere `ANTHROPIC_API_KEY`): en la página del menú aparece un botón con el que
   tus comensales le preguntan a la IA qué pedir. Recomienda solo platillos de tu menú con sus precios, no recomienda
   los agotados y no toma pedidos. Se prende o apaga en el editor → **Apariencia** → «Chat de recomendaciones con IA».
   Mantén el menú al día (precios, agotados, descripciones): es lo único que la IA conoce.

### Clientes

1. **Clientes → Nuevo cliente**: nombre, contacto, WhatsApp y notas.
2. Asigna códigos al cliente desde el código o con selección múltiple.
3. **Acceso de clientes**: activa el acceso, define un usuario y genera la contraseña. Elige qué puede editar en cada
   código (permisos) y si puede ver sus estadísticas.
4. **Reporte mensual**: genera el enlace firmado (página y PDF) y compártelo por WhatsApp.

### Cobranza

1. **Cobranza → Nuevo plan**: cliente, periodo (mensual o anual), monto, próxima fecha de cobro, días de gracia (0–60)
   y si se suspende automáticamente.
2. Asigna los códigos que cubre el plan. Los códigos sin plan nunca se suspenden.
3. Cuando el cliente paga, **Registrar pago**: se genera un folio y un recibo, y la fecha de cobro avanza.
4. Estados: **al corriente**, **por vencer** (≤ 7 días), **vencido** (en días de gracia), **suspendido** (los códigos
   muestran «Servicio suspendido») y **pausado**.
5. Usa **WhatsApp** para mandar recordatorios con el mensaje ya escrito.

### Inventario

1. **Inventario → Nuevo material**: placas, chips NFC, stickers… con existencia mínima y costo.
2. Registra movimientos: **entrada** (compra), **entrega** (a un cliente), **merma** o **ajuste**.
3. Cuando la existencia baja del mínimo aparece en «hay que reponer» y en el **Resumen**.

### Estadísticas y resumen

- Cada código muestra lecturas por día, hora, dispositivo, sistema y QR vs. NFC.
- El **Resumen** del panel muestra clientes en riesgo (30 días sin lecturas), cobros próximos y vencidos e inventario bajo.

### Asistente

En **Asistente** escribe con tus palabras:

- «¿Cuántos chips NFC me quedan?»
- «Mándame el reporte de octubre de Café La Esquina»

Solo consulta datos; nunca cambia nada. Cada consulta queda en el Registro de actividad.

### Papelera, actividad y respaldos

- **Papelera**: los códigos borrados se guardan 30 días; puedes restaurarlos.
- **Actividad**: quién hizo qué y cuándo (administrador, cliente, sistema o MCP).
- **Respaldos**: se hace uno automático cada semana; puedes crear uno manual y descargarlo (`.json.gz`).
  Para restaurar: `php artisan qr:import-backup archivo.json.gz`.

## Parte 2 · Cliente (negocio)

1. Entra a `https://tu-dominio.com/cliente` con el usuario y la contraseña que te dio el administrador.
2. Verás tus códigos. Según lo que te hayan permitido puedes:
   - cambiar el enlace, el archivo, la tarjeta, el Wi-Fi o el menú;
   - marcar platillos agotados;
   - usar **Cargar desde foto** y **Escribir con IA** en el menú;
   - prender o apagar el chat «¿Qué te recomiendo?» de tu menú;
   - ver tus estadísticas.
3. Si el administrador lo permite, cambia tu contraseña desde tu cuenta.
4. Toca **Salir** al terminar, sobre todo en equipos compartidos.

## Preguntas frecuentes

| Pregunta | Respuesta |
|---|---|
| ¿Si cambio el contenido tengo que reimprimir? | No. El QR apunta al servidor; solo cambia lo que guarda el código. |
| ¿Puedo cambiar el dominio después de imprimir? | No conviene: `QR_BASE_URL` va dentro de cada QR impreso. |
| ¿Por qué no veo país o ciudad en las estadísticas? | El servidor no los conoce; se guardan día, hora, dispositivo, sistema y QR/NFC. |
| ¿Por qué no cuenta mis escaneos de prueba? | No se cuentan las visitas desde el navegador con la sesión del panel abierta. |
| Olvidé la contraseña del panel | Cámbiala en el `.env` del servidor; se cierran todas las sesiones. |
| El Asistente, «Cargar desde foto» o «Escribir con IA» dicen que están apagados | Falta `ANTHROPIC_API_KEY` en `.env`. |
| No aparece el botón «¿Qué te recomiendo?» en el menú | Falta `ANTHROPIC_API_KEY`, el menú no tiene platillos o el chat está apagado en *Apariencia*. |
| El chat dice que ya contestó muchas preguntas hoy | Llegó al tope diario de ese menú (`MENU_CHAT_DAILY`, 200 por omisión). Se reinicia al día siguiente. |
| No aparece «Grabar chip» | Web NFC solo funciona en Chrome para Android. |
