<?php

namespace App\Mcp\Tools;

use App\Support\Inventory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\ResponseFactory;

/** «¿Cuántas placas y chips me quedan?»: existencia por material, mínimo y qué hay que reponer (igual que la sección Inventario). */
#[Name('inventario')]
#[Title('Inventario de placas y chips')]
#[Description('Existencia de cada material (placas, chips NFC, stickers y otros), su mínimo y cuáles están en el mínimo o por debajo (hay que reponer). '
    . 'Son los mismos números que la sección Inventario del panel. Solo consulta, no cambia nada.')]
#[IsReadOnly]
#[IsIdempotent]
class InventarioTool extends Tool
{
    private const KIND_LABEL = ['placa' => 'Placa', 'nfc' => 'Chip NFC', 'sticker' => 'Sticker', 'otro' => 'Otro'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->enum(Inventory::KINDS)->description('Opcional: solo un tipo de material (placa, nfc, sticker u otro). Sin él, todo el inventario.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $kind = $request->get('tipo');
        if ($kind !== null && $kind !== '' && !in_array($kind, Inventory::KINDS, true)) {
            return Response::error('Tipo no válido: usa placa, nfc, sticker u otro.');
        }
        $items = Inventory::items();
        if (!$items) return Response::text('Todavía no hay material registrado en la sección Inventario.');
        if ($kind) {
            $items = array_values(array_filter($items, fn ($i) => $i->kind === $kind));
            if (!$items) return Response::text('No hay material de tipo «' . self::KIND_LABEL[$kind] . '» en el inventario.');
        }

        $rows = array_map(fn ($i) => [
            'id' => $i->id,
            'nombre' => $i->name,
            'tipo' => self::KIND_LABEL[$i->kind] ?? self::KIND_LABEL['otro'],
            'existencia' => $i->stock,
            'minimo' => $i->min_stock,
            'entregados' => $i->delivered,
            'reponer' => Inventory::isLow($i),
        ], $items);

        $byKind = [];
        foreach ($rows as $r) $byKind[$r['tipo']] = ($byKind[$r['tipo']] ?? 0) + $r['existencia'];

        return Response::structured([
            'materiales' => $rows,
            'existencia_por_tipo' => $byKind,
            'por_reponer' => array_values(array_map(fn ($r) => $r['nombre'], array_filter($rows, fn ($r) => $r['reponer']))),
        ]);
    }
}
