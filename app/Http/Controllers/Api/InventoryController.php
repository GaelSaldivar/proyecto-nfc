<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Respond;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Inventario de placas, chips NFC y material (existencia = suma de movimientos). */
class InventoryController extends Controller
{
    private const KINDS = ['placa', 'nfc', 'sticker', 'otro'];
    private const REASONS = ['entrada' => 1, 'entrega' => -1, 'merma' => -1, 'ajuste' => 0];

    private function fields(array $b, array $base = []): array
    {
        $v = array_merge($base, $b);
        $name = mb_substr(trim((string) ($v['name'] ?? '')), 0, 80);
        if ($name === '') return ['error' => 'Escribe el nombre (por ejemplo «Placa Reseñas 10×15» o «Chip NFC NTAG215»).'];
        $minRaw = $v['minStock'] ?? $v['min_stock'] ?? 0;
        if (!is_numeric($minRaw ?: 0)) return ['error' => 'El mínimo no es válido.'];
        $min = (int) round((float) ($minRaw ?: 0));
        if (!($min >= 0 && $min <= 100000)) return ['error' => 'El mínimo no es válido.'];
        $cost = array_key_exists('unitCost', $v) ? $v['unitCost'] : ($v['unit_cost'] ?? null);
        $unit = null;
        if ($cost !== '' && $cost !== null) {
            if (!is_numeric($cost)) return ['error' => 'El costo no es válido.'];
            $unit = round((float) $cost, 2);
            if (!($unit >= 0 && $unit <= 1e6)) return ['error' => 'El costo no es válido.'];
        }
        return ['f' => ['name' => $name, 'kind' => in_array($v['kind'] ?? null, self::KINDS, true) ? $v['kind'] : 'otro', 'min_stock' => $min, 'unit_cost' => $unit,
            'notes' => mb_substr(trim((string) ($v['notes'] ?? '')), 0, 300) ?: null]];
    }

    private function stockOf(string $id): int
    {
        return (int) DB::table('inventory_moves')->where('item_id', $id)->sum('qty');
    }

    public function index()
    {
        $items = DB::select("SELECT i.*, CAST(COALESCE(SUM(m.qty), 0) AS SIGNED) AS stock, CAST(COALESCE(SUM(CASE WHEN m.reason = 'entrega' THEN -m.qty ELSE 0 END), 0) AS SIGNED) AS delivered
            FROM inventory_items i LEFT JOIN inventory_moves m ON m.item_id = i.id GROUP BY i.id ORDER BY i.name");
        foreach ($items as $i) $i->unit_cost = Util::num($i->unit_cost);
        $moves = DB::select('SELECT m.*, i.name AS item_name, c.name AS client_name FROM inventory_moves m JOIN inventory_items i ON i.id = m.item_id
            LEFT JOIN clients c ON c.id = m.client_id ORDER BY m.id DESC LIMIT 300');
        return Respond::json(['items' => $items, 'moves' => $moves]);
    }

    public function store(Request $req)
    {
        $b = $this->body($req);
        $v = $this->fields($b);
        if (isset($v['error'])) return Respond::error($v['error'], 400);
        $initial = is_numeric($b['initial'] ?? 0) ? (int) round((float) ($b['initial'] ?? 0)) : -1;
        if (!($initial >= 0 && $initial <= 100000)) return Respond::error('La cantidad inicial no es válida.', 400);
        $id = Util::randomId(10);
        $t = Util::now();
        DB::transaction(function () use ($id, $v, $t, $initial) {
            DB::table('inventory_items')->insert(['id' => $id, ...$v['f'], 'created_at' => $t, 'updated_at' => $t]);
            if ($initial) DB::table('inventory_moves')->insert(['item_id' => $id, 'qty' => $initial, 'reason' => 'entrada', 'note' => 'Existencia inicial', 'at' => $t]);
        });
        Activity::log($req, 'admin', 'inventario', null, "Nuevo material: {$v['f']['name']}" . ($initial ? " ({$initial})" : ''));
        return Respond::json(['ok' => true, 'id' => $id], 201);
    }

    public function update(Request $req, string $id)
    {
        $item = DB::table('inventory_items')->where('id', $id)->first();
        if (!$item) return Respond::error('Ese material no existe.', 404);
        $v = $this->fields($this->body($req), (array) $item);
        if (isset($v['error'])) return Respond::error($v['error'], 400);
        DB::table('inventory_items')->where('id', $id)->update([...$v['f'], 'updated_at' => Util::now()]);
        return Respond::json(['ok' => true]);
    }

    public function destroy(Request $req, string $id)
    {
        $item = DB::table('inventory_items')->where('id', $id)->first();
        if (!$item) return Respond::error('Ese material no existe.', 404);
        DB::transaction(function () use ($id) {
            DB::table('inventory_moves')->where('item_id', $id)->delete();
            DB::table('inventory_items')->where('id', $id)->delete();
        });
        Activity::log($req, 'admin', 'inventario', null, "Eliminó el material {$item->name}");
        return Respond::json(['ok' => true]);
    }

    public function move(Request $req, string $id)
    {
        $item = DB::table('inventory_items')->where('id', $id)->first();
        if (!$item) return Respond::error('Ese material no existe.', 404);
        $b = $this->body($req);
        $reason = is_string($b['reason'] ?? null) && array_key_exists($b['reason'], self::REASONS) ? $b['reason'] : null;
        if (!$reason) return Respond::error('Elige el tipo de movimiento.', 400);
        $n = is_numeric($b['qty'] ?? null) ? (int) round((float) $b['qty']) : 0;
        if (!(abs($n) >= 1 && abs($n) <= 100000) || ($reason !== 'ajuste' && $n < 0)) return Respond::error('La cantidad no es válida.', 400);
        $qty = $reason === 'ajuste' ? $n : self::REASONS[$reason] * $n;
        $stock = $this->stockOf($id);
        if ($stock + $qty < 0) return Respond::error("Solo tienes {$stock} en existencia.", 400);
        $client = !empty($b['clientId']) ? DB::table('clients')->select('id', 'name')->where('id', (string) $b['clientId'])->first() : null;
        if (!empty($b['clientId']) && !$client) return Respond::error('Ese cliente no existe.', 404);
        DB::table('inventory_moves')->insert(['item_id' => $id, 'qty' => $qty, 'reason' => $reason, 'client_id' => $client?->id,
            'note' => mb_substr(trim((string) ($b['note'] ?? '')), 0, 200) ?: null, 'at' => Util::now()]);
        $verb = ['entrada' => 'Entraron', 'entrega' => 'Se entregaron', 'merma' => 'Merma de', 'ajuste' => 'Ajuste de'][$reason];
        Activity::log($req, 'admin', 'inventario', null, "{$verb} " . abs($qty) . " · {$item->name}" . ($client ? " a {$client->name}" : ''));
        return Respond::json(['ok' => true, 'stock' => $stock + $qty]);
    }
}
