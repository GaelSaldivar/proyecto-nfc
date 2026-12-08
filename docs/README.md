# Documentación de Skyzo · QR dinámicos y NFC

Complementa el [README principal](../README.md), que explica qué hace el sistema, cómo instalarlo y cómo publicarlo.
Aquí está el detalle técnico y la guía de uso.

| Documento | Para quién | Qué contiene |
|---|---|---|
| [Arquitectura](arquitectura.md) | Desarrolladores | Capas, flujo de una lectura, middleware, módulos de `app/Support`, IA y MCP |
| [Base de datos](base-de-datos.md) | Desarrolladores | Las 15 tablas, sus columnas importantes y cómo se relacionan |
| [API del panel](api.md) | Desarrolladores | Todas las rutas: públicas, acceso de clientes, sesión y API JSON del panel |
| [Manual de uso](manual-de-uso.md) | Administrador y clientes | Paso a paso: crear códigos, grabar NFC, menú, cobranza, inventario, reportes |
| [Presentación](presentacion/Skyzo-presentacion.pptx) | Exposición del proyecto | Diapositivas con el problema, la solución, la arquitectura, la IA y el equipo |
| [Capturas](capturas/) | Todos | Pantallas del panel y de lo que ve quien escanea (datos de ejemplo) |

## Glosario

| Término | Significado |
|---|---|
| **Código** | Identificador corto (`abc123`) que va dentro del QR o del chip. Lo que abre se cambia desde el panel. |
| **Lectura** | Un escaneo real del QR (`/r/…`) o del chip NFC (`/n/…`). No cuentan robots ni vistas previas. |
| **Contenido** (`kind`) | Lo que muestra el código: `url`, `file`, `card` (tarjeta), `menu`, `wifi` o `empty`. |
| **Lote** | Grupo de códigos creados juntos para imprimir y asignar después. |
| **Placa** | Diseño impreso de 10 × 15 cm con un QR colocado encima. |
| **Cliente** | Negocio dueño de uno o varios códigos; puede tener acceso propio en `/cliente`. |
| **Plan** | Cobro mensual o anual que cubre uno o varios códigos; si se vence y pasan los días de gracia, se suspenden. |
| **MCP** | *Model Context Protocol*: permite que un asistente de IA consulte el sistema con herramientas de solo lectura. |
