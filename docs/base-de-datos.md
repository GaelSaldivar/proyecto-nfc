# Base de datos

MySQL 8 con `utf8mb4`. Todo el esquema está en una migración:
`database/migrations/2026_11_26_000000_create_qr_tables.php`.

Convenciones:

- **Fechas** como texto ISO 8601 en UTC (`2026-11-26T10:00:00.000Z`) en columnas `ascii_bin` de 30 caracteres.
  Las fechas de cobranza (`next_due`, `paid_at`) son días `YYYY-MM-DD` en hora de Torreón.
- **Códigos e ids** en `ascii_bin`: distinguen mayúsculas y minúsculas.
- No hay llaves foráneas declaradas: las relaciones se respetan desde `app/Support`.
- Los datos con forma libre (tarjeta, menú, Wi-Fi, permisos) se guardan como JSON en columnas de texto.

## Diagrama

```mermaid
erDiagram
    clients ||--o{ qrs : "tiene"
    plans ||--o{ qrs : "cubre"
    clients ||--o{ plans : "paga"
    plans ||--o{ payments : "recibe"
    qrs ||--o{ scans : "registra"
    qrs ||--o{ history : "cambios de destino"
    qrs ||--o{ activity : "aparece en"
    inventory_items ||--o{ inventory_moves : "movimientos"
    clients ||--o{ inventory_moves : "entregas"

    qrs {
        string code PK
        bigint seq
        string name
        string kind "url|file|card|menu|wifi|empty"
        text destination
        int scans
        string client_id FK
        string plan_id FK
        mediumtext card "JSON"
        mediumtext menu "JSON"
        text wifi "JSON"
    }
    clients {
        string id PK
        string name
        string whatsapp
        string portal_user UK
        string portal_pw "cifrada o hash"
    }
    plans {
        string id PK
        string client_id FK
        string period "mensual|anual"
        double amount
        string next_due
        int grace_days
        bool auto_suspend
    }
    payments {
        string id PK
        int folio
        string plan_id FK
        double amount
        string paid_at
    }
    scans {
        bigint id PK
        string code FK
        string at
        string device
        string os
        string source "qr|nfc"
    }
    inventory_items {
        string id PK
        string name
        string kind
        int min_stock
    }
    inventory_moves {
        bigint id PK
        string item_id FK
        int qty "+ entra / − sale"
        string reason "entrada|entrega|merma|ajuste"
    }
```

## Tablas

### Códigos y lecturas

| Tabla | Para qué | Columnas clave |
|---|---|---|
| `qrs` | Un registro por código | `code` (PK), `seq` (orden de creación, autoincremental), `kind`, `destination`, `active`, `scans`, `last_scan_at`, `fg`/`bg`/`logo` (diseño), `file_*` (archivo), `card`/`menu`/`wifi` (JSON), `perms` (qué puede editar el cliente), `batch`, `nfc_at`, `client_id`, `plan_id` |
| `scans` | Una fila por lectura real | `code`, `at`, `device`, `os`, `source` (`qr`/`nfc`); `country`/`city` quedan vacíos. Índices `(code, at)` y `(at)` |
| `history` | Historial de destinos de cada código | `code`, `destination`, `at`, `by` |
| `trash` | Papelera: el código borrado completo en JSON durante 30 días | `code`, `data`, `deleted_at` |
| `designs` | Diseños de placas de 10 × 15 cm | medidas en mm, posición y tamaño del recuadro del QR (`box_x`, `box_y`, `box_s`) |
| `stored_files` | Metadatos de archivos en `storage/app/qr` | `key`, `type`, `name`, `size` |

### Clientes y cobranza

| Tabla | Para qué | Columnas clave |
|---|---|---|
| `clients` | Negocios | `name`, `contact`, `whatsapp`, `portal_user` (único), `portal_pw`, `portal_enabled`, `portal_stats`, `portal_pw_change` |
| `plans` | Planes de cobro | `period`, `amount`, `next_due`, `anchor_day` (día de cobro), `grace_days` (0–60), `auto_suspend`, `active` |
| `payments` | Pagos con folio | `folio`, `amount`, `periods`, `period_from`/`period_to`, `paid_at`, `method`. Guarda copia de `plan_name` y `client_name` para el recibo |

**Estado de un plan** (`Support\Billing::status`):

| Estado | Condición |
|---|---|
| Al corriente | Faltan más de 7 días para `next_due` |
| Por vencer | Faltan de 0 a 7 días |
| Vencido | Ya pasó, pero dentro de `grace_days` (o `auto_suspend` apagado) |
| Suspendido | Pasaron los días de gracia: sus códigos muestran «Servicio suspendido» |
| Pausado | `active = 0` |

### Inventario

| Tabla | Para qué |
|---|---|
| `inventory_items` | Placas, chips NFC, stickers… con `min_stock` y `unit_cost` |
| `inventory_moves` | Movimientos: `qty` positiva entra, negativa sale; `reason` = `entrada`, `entrega`, `merma`, `ajuste`; `client_id` en entregas |

La existencia es la suma de `qty` de sus movimientos; si queda por debajo de `min_stock` aparece en «hay que reponer».

### Seguridad y sistema

| Tabla | Para qué |
|---|---|
| `admin_sessions` | Sesiones del panel. `id` = SHA-256 de la cookie (nunca se guarda el valor). `pw_fp` = huella de la contraseña: si cambia, se cierran todas |
| `login_attempts` | Intentos fallidos y bloqueos escalonados por IP o clave |
| `activity` | Registro de actividad: `actor` (`admin`, `cliente`, `sistema`, `mcp`), `action`, `code`, `detail`, `ip`, `device` |
| `backups` | Respaldos (`bytes`, `parts`, `rows`, `auto`); el archivo va en el almacén como `bk/<id>/<parte>` |
| `cache`, `jobs` | Tablas estándar de Laravel (límites por minuto y cola) |

## Contraseñas de clientes

Nunca quedan legibles:

- `enc$…` → cifrada con **AES-GCM** (llave derivada de `QR_SESSION_SECRET`), para que el administrador pueda volver a
  mostrarla al cliente.
- `pbkdf2$…` → hash **PBKDF2** cuando el cliente la cambió él mismo.

La tarea diaria revisa que no haya ninguna en texto plano.
