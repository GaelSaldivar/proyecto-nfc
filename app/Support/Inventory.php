<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Inventario de placas, chips NFC y material: existencia = suma de movimientos. La usan la sección Inventario y el MCP. */
class Inventory
{
    public const KINDS = ['placa', 'nfc', 'sticker', 'otro'];

    /** Material con su existencia y lo entregado, ordenado por nombre (lo que muestra la sección Inventario) */
    public static function items(): array
    {
        $items = DB::select("SELECT i.*, CAST(COALESCE(SUM(m.qty), 0) AS SIGNED) AS stock, CAST(COALESCE(SUM(CASE WHEN m.reason = 'entrega' THEN -m.qty ELSE 0 END), 0) AS SIGNED) AS delivered
            FROM inventory_items i LEFT JOIN inventory_moves m ON m.item_id = i.id GROUP BY i.id ORDER BY i.name");
        foreach ($items as $i) {
            $i->unit_cost = Util::num($i->unit_cost);
            $i->stock = (int) $i->stock;
            $i->delivered = (int) $i->delivered;
            $i->min_stock = (int) $i->min_stock;
        }
        return $items;
    }

    /** «Hay que reponer»: tiene mínimo y la existencia está en él o por debajo (igual que la tarjeta del panel) */
    public static function isLow(object $item): bool
    {
        return $item->min_stock > 0 && $item->stock <= $item->min_stock;
    }
}
