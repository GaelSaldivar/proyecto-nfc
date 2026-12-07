<?php

namespace App\Support;

/**
 * Limpia el borrador que sale de «Menú desde foto» antes de mandarlo al editor: precios escritos de muchas formas,
 * tamaños, secciones vacías o repetidas, platillos repetidos y los límites del menú. Al final pasa por
 * Menu::sanitize(), igual que un menú que se guarda, para que el editor nunca reciba algo que no podría guardar.
 */
class MenuDraft
{
    /**
     * @param  array  $raw  ['sections' => [...]] tal como lo devolvió la IA
     * @return array{sections?: list<array>, warnings?: list<string>, count?: int, error?: string}
     */
    public static function clean(array $raw, string $mode = 'menu'): array
    {
        $warnings = [];
        $L = Menu::LIMITS;
        $fallback = $mode === 'catalogo' ? 'Productos' : 'Platillos';
        $sections = [];   // nombre normalizado => sección
        foreach (is_array($raw['sections'] ?? null) ? $raw['sections'] : [] as $s) {
            if (!is_array($s)) continue;
            $name = self::cut($s['name'] ?? '', 60) ?: $fallback;
            $key = self::key($name);
            $sections[$key] ??= ['name' => $name, 'description' => self::cut($s['description'] ?? '', 200), 'items' => []];
            foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $it) {
                $item = is_array($it) ? self::item($it, $warnings) : null;
                if (!$item) continue;
                $dup = self::key($item['name']);
                $existing = &$sections[$key]['items'][$dup];
                if ($existing === null) { $existing = $item; }
                elseif ($existing['price'] === null && !$existing['variants']) {   // repetido: se queda el primero, completando lo que le faltaba
                    $existing['price'] = $item['price'];
                    $existing['variants'] = $item['variants'];
                }
                if ($existing['description'] === '') $existing['description'] = $item['description'];
                unset($existing);
            }
        }

        // Límites del menú: se recorta y se avisa (mejor un borrador incompleto que uno que no se puede guardar)
        $out = [];
        $total = 0;
        $cutItems = 0;
        foreach ($sections as $s) {
            $items = array_values($s['items']);
            if (!$items) continue;   // secciones vacías fuera
            if (count($out) >= $L['sections']) { $cutItems += count($items); continue; }
            $room = min($L['items'], $L['total'] - $total);
            if (count($items) > $room) { $cutItems += count($items) - max(0, $room); $items = array_slice($items, 0, max(0, $room)); }
            if (!$items) continue;
            $total += count($items);
            $out[] = ['name' => $s['name'], 'description' => $s['description'], 'items' => $items];
        }
        if ($cutItems) {
            $warnings[] = "La foto trae más de lo que cabe en un menú (hasta {$L['sections']} secciones, {$L['items']} por sección y {$L['total']} en total): se dejaron fuera {$cutItems}.";
        }
        if (!$out) return ['error' => 'No encontramos ' . ($mode === 'catalogo' ? 'productos' : 'platillos') . ' en la foto. Prueba con una foto más cerca, derecha y con buena luz.'];

        $r = Menu::sanitize(['name' => 'Borrador', 'mode' => $mode, 'sections' => $out]);
        if (isset($r['error'])) return ['error' => 'El borrador no quedó bien: ' . $r['error']];
        return ['sections' => $r['menu']['sections'], 'warnings' => $warnings, 'count' => $total];
    }

    /** Un platillo: nombre, descripción, precio o tamaños y etiquetas. null si no tiene nombre. */
    private static function item(array $it, array &$warnings): ?array
    {
        $name = self::cut($it['name'] ?? '', 80);
        if ($name === '') return null;
        $variants = [];
        foreach (is_array($it['variants'] ?? null) ? $it['variants'] : [] as $v) {
            if (!is_array($v)) continue;
            $label = self::cut($v['label'] ?? '', 30);
            $price = self::price($v['price'] ?? null);
            if ($label === '' && $price === null) continue;
            if ($price === null) { $warnings[] = "No se leyó el precio de «{$name} · {$label}»."; continue; }
            $variants[] = ['label' => $label !== '' ? $label : 'Opción ' . (count($variants) + 1), 'price' => $price];
        }
        $price = $variants ? null : self::price($it['price'] ?? null);
        // «45 / 70» con «Chica / Grande» en el nombre o la descripción → tamaños
        if (!$variants && $price === null && is_string($it['price'] ?? null)) {
            $variants = self::splitSizes($it['price'], is_string($it['description'] ?? null) ? $it['description'] : '') ?: self::splitSizes($it['price'], $name);
        }
        if (count($variants) > Menu::LIMITS['variants']) {
            $warnings[] = "«{$name}» tiene más de " . Menu::LIMITS['variants'] . ' tamaños: se dejaron los primeros.';
            $variants = array_slice($variants, 0, Menu::LIMITS['variants']);
        }
        $tags = [];
        foreach (is_array($it['tags'] ?? null) ? $it['tags'] : [] as $t) {
            if (is_string($t) && array_key_exists($t, Menu::TAGS) && !in_array($t, $tags, true)) $tags[] = $t;
        }
        return ['name' => $name, 'description' => self::cut($it['description'] ?? '', 400), 'price' => $price, 'variants' => $variants, 'tags' => $tags, 'available' => true];
    }

    /**
     * Precio en pesos. Acepta 120, "120", "$120.00", "$ 120 MXN", "120,50" (decimales con coma) y "1,500" o "1.500" (miles).
     * Lo que no se entienda queda vacío: nunca se inventa.
     */
    public static function price(mixed $v): int|float|null
    {
        if (is_int($v) || is_float($v)) return is_finite((float) $v) && $v >= 0 && $v <= 1e6 ? Util::num((float) $v) : null;
        if (!is_string($v)) return null;
        $s = mb_strtolower(trim($v));
        $s = preg_replace('/\s*(mxn|m\.n\.|pesos?|mn)\s*$/u', '', $s);
        $s = preg_replace('/[$\s]/u', '', $s);
        if ($s === '' || !preg_match('/^\d[\d.,]*$/', $s)) return null;
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $s)) $s = preg_replace('/[.,]/', '', $s);    // 1,500 · 1.500 · 12,500
        elseif (preg_match('/^(\d+)[.,](\d{1,2})$/', $s, $m)) $s = $m[1] . '.' . $m[2];         // 120.50 · 120,50
        elseif (!ctype_digit($s)) return null;
        $n = (float) $s;
        return $n <= 1e6 ? Util::num($n) : null;
    }

    /** «45 / 70» y «Chica / Grande» → [['label' => 'Chica', 'price' => 45], ['label' => 'Grande', 'price' => 70]] */
    private static function splitSizes(string $price, string $text): array
    {
        $prices = array_map('trim', preg_split('#\s*/\s*#', $price));
        if (count($prices) < 2) return [];
        $nums = array_map([self::class, 'price'], $prices);
        if (in_array(null, $nums, true)) return [];
        if (!preg_match('#([\p{L} ]{2,20}(?:\s*/\s*[\p{L} ]{2,20})+)#u', $text, $m)) return [];
        $labels = array_values(array_filter(array_map(fn ($l) => self::cut($l, 30), preg_split('#\s*/\s*#u', $m[1]))));
        if (count($labels) !== count($nums)) return [];
        return array_map(fn ($l, $n) => ['label' => $l, 'price' => $n], $labels, $nums);
    }

    private static function cut(mixed $v, int $max): string
    {
        $s = is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v)) : '';
        return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
    }

    /** Para comparar nombres: sin acentos, mayúsculas ni signos */
    private static function key(string $s): string
    {
        $s = \Normalizer::normalize(mb_strtolower($s), \Normalizer::FORM_D) ?: mb_strtolower($s);
        return trim(preg_replace('/[^a-z0-9ñ]+/u', ' ', preg_replace('/\p{Mn}/u', '', $s)));
    }
}
