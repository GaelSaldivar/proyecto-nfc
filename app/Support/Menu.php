<?php

namespace App\Support;
/** Menú digital: validación de los datos (secciones y platillos), horarios y utilidades. */

class Menu
{
    public const TAGS = [
        'recomendado' => '⭐ Recomendado', 'nuevo' => '✨ Nuevo', 'picante' => '🌶️ Picante',
        'vegetariano' => '🥕 Vegetariano', 'vegano' => '🌱 Vegano', 'singluten' => '🌾 Sin gluten',
        'oferta' => '🏷️ Oferta', 'masvendido' => '🔥 Más vendido', 'pedido' => '📦 Sobre pedido', 'ultimas' => '⏳ Últimas piezas',
    ];
    public const WORDS = [
        'menu' => ['title' => 'Menú', 'the' => 'menú', 'item' => 'platillo', 'items' => 'platillos', 'featured' => 'Recomendados', 'featuredLong' => 'Recomendados de la casa', 'preparing' => 'Estamos preparando nuestro menú', 'digital' => 'Menú digital',
            'soldOut' => 'Agotado', 'soldOutLong' => 'Agotado por ahora', 'promo' => 'Promoción', 'promoToday' => 'Promoción de hoy', 'star' => 'Recomendado', 'groups' => 'Turnos del menú', 'now' => 'Ahora', 'closed' => 'Ahora no se sirve'],
        'catalogo' => ['title' => 'Catálogo', 'the' => 'catálogo', 'item' => 'producto', 'items' => 'productos', 'featured' => 'Destacados', 'featuredLong' => 'Destacados', 'preparing' => 'Estamos preparando nuestro catálogo', 'digital' => 'Catálogo digital',
            'soldOut' => 'No disponible', 'soldOutLong' => 'No disponible por ahora', 'promo' => 'Oferta', 'promoToday' => 'Oferta de hoy', 'star' => 'Destacado', 'groups' => 'Categorías', 'now' => '', 'closed' => ''],
    ];
    public const LIMITS = ['sections' => 40, 'items' => 150, 'total' => 500, 'variants' => 6, 'promos' => 12, 'groups' => 8];
    private const PHONE_RE = '/^[0-9+()\-.\s]{7,30}$/';
    private const ID_RE = '/^[a-z0-9]{4,20}$/';
    public const PHOTO_RE = '/^[a-z0-9]{16}$/';
    private const TIME_RE = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public static function tagLabel(array $m, string $t): string
    {
        return ($m['mode'] ?? 'menu') === 'catalogo' && $t === 'recomendado' ? '⭐ Destacado' : (self::TAGS[$t] ?? $t);
    }

    private static function rid(): string { return Util::randomId(10); }

    private static function list($v): array { return is_array($v) && array_is_list($v) ? $v : []; }

    private static function text($v, int $max, string $what): string
    {
        $s = trim(preg_replace('/\r\n?/', "\n", is_scalar($v) && !is_bool($v) ? (string) $v : ''));
        if (mb_strlen($s) > $max) throw new MenuBad("{$what} es demasiado largo (máximo {$max} caracteres).");
        return $s;
    }

    /** Acepta 120, "120", "$120.50", "120,50" o "1,500" */
    private static function money($v, string $what)
    {
        if ($v === null || $v === '') return null;
        if (is_bool($v) || is_array($v)) throw new MenuBad("El precio de {$what} no es válido.");
        if (is_int($v) || is_float($v)) $s = $v;
        else {
            $s = preg_replace('/[$\s]/u', '', (string) $v);
            $s = preg_replace('/,(\d{1,2})$/', '.$1', $s);
            $s = str_replace(',', '', $s);
            if ($s === '') return null;
        }
        if (!is_numeric($s)) throw new MenuBad("El precio de {$what} no es válido.");
        $n = (float) $s;
        if (!is_finite($n) || $n < 0 || $n > 1e6) throw new MenuBad("El precio de {$what} no es válido.");
        return Util::num($n);
    }

    /** Días de la semana (0 = domingo … 6 = sábado). Vacío = todos los días. */
    private static function daysOf($v): array
    {
        $d = [];
        foreach (self::list($v) as $x) {
            if (is_numeric($x) && (float) $x == (int) $x && (int) $x >= 0 && (int) $x <= 6) $d[(int) $x] = true;
        }
        $d = array_keys($d);
        sort($d);
        return count($d) === 7 ? [] : $d;
    }

    private static function whenOf($v, string $what): ?array
    {
        if (!is_array($v)) return null;
        $days = self::daysOf($v['days'] ?? null);
        $from = is_string($v['from'] ?? null) && preg_match(self::TIME_RE, $v['from']) ? $v['from'] : '';
        $to = is_string($v['to'] ?? null) && preg_match(self::TIME_RE, $v['to']) ? $v['to'] : '';
        if ($from === '' && $to === '' && !$days) return null;
        if (($from === '') !== ($to === '')) throw new MenuBad("En el horario de «{$what}» completa la hora de inicio y la de fin.");
        if ($from !== '' && $from === $to) throw new MenuBad("En el horario de «{$what}» la hora de inicio y la de fin son iguales.");
        return ['days' => $days, 'from' => $from, 'to' => $to];
    }

    /** Limpia y valida el menú. Devuelve ['menu' => …] o ['error' => …]. */
    public static function sanitize($input): array
    {
        try {
            $src = is_array($input) ? $input : [];
            $str = fn ($k) => is_string($src[$k] ?? null) ? $src[$k] : '';
            $m = [
                'name' => self::text($src['name'] ?? '', 80, 'El nombre del negocio'),
                'tagline' => self::text($src['tagline'] ?? '', 200, 'La descripción'),
                'whatsapp' => self::text($src['whatsapp'] ?? '', 30, 'El WhatsApp'),
                'phone' => self::text($src['phone'] ?? '', 30, 'El teléfono'),
                'address' => self::text($src['address'] ?? '', 200, 'La dirección'),
                'hours' => self::text($src['hours'] ?? '', 300, 'El horario'),
                'note' => self::text($src['note'] ?? '', 300, 'La nota'),
                'color' => preg_match(Util::COLOR_RE, $str('color')) ? $src['color'] : '#b45309',
                'theme' => $str('theme') === 'oscuro' ? 'oscuro' : 'claro',
                'layout' => $str('layout') === 'cuadricula' ? 'cuadricula' : 'lista',
                'style' => $str('style') === 'carta' ? 'carta' : 'moderno',
                'mode' => $str('mode') === 'catalogo' ? 'catalogo' : 'menu',
                'currency' => $str('currency') === 'USD' ? 'USD' : 'MXN',
                'chat' => $str('chat') === 'no' ? 'no' : 'si',   // chat «¿Qué me recomiendas?» en la página pública
                'logo' => preg_match(self::PHOTO_RE, $str('logo')) ? $src['logo'] : null,
                'cover' => preg_match(self::PHOTO_RE, $str('cover')) ? $src['cover'] : null,
                'sections' => [],
            ];
            $cat = $m['mode'] === 'catalogo';
            if ($m['name'] === '') throw new MenuBad('Escribe el nombre del negocio.');
            $gs = self::list($src['groups'] ?? null);
            if (count($gs) > self::LIMITS['groups']) throw new MenuBad('Puede haber hasta ' . self::LIMITS['groups'] . ' ' . ($cat ? 'categorías' : 'turnos') . '.');
            $gids = [];
            $m['groups'] = [];
            foreach ($gs as $raw) {
                $go = is_array($raw) ? $raw : [];
                $name = self::text($go['name'] ?? '', 40, $cat ? 'El nombre de una categoría' : 'El nombre de un turno');
                if ($name === '') throw new MenuBad($cat ? 'Hay una categoría sin nombre.' : 'Hay un turno sin nombre.');
                $gid = is_string($go['id'] ?? null) && preg_match(self::ID_RE, $go['id']) && !isset($gids[$go['id']]) ? $go['id'] : self::rid();
                $gids[$gid] = true;
                $m['groups'][] = ['id' => $gid, 'name' => $name, 'when' => $cat ? null : self::whenOf($go['when'] ?? null, $name)];
            }
            if ($m['whatsapp'] !== '' && !preg_match(self::PHONE_RE, $m['whatsapp'])) throw new MenuBad('El WhatsApp no parece válido.');
            if ($m['phone'] !== '' && !preg_match(self::PHONE_RE, $m['phone'])) throw new MenuBad('El teléfono no parece válido.');
            $secs = self::list($src['sections'] ?? null);
            if (count($secs) > self::LIMITS['sections']) throw new MenuBad('El menú puede tener hasta ' . self::LIMITS['sections'] . ' secciones.');
            $ids = [];
            $uniq = function ($id) use (&$ids) {
                $v = is_string($id) && preg_match(self::ID_RE, $id) && !isset($ids[$id]) ? $id : self::rid();
                $ids[$v] = true;
                return $v;
            };
            $total = 0;
            foreach ($secs as $raw) {
                $so = is_array($raw) ? $raw : [];
                $name = self::text($so['name'] ?? '', 60, 'El nombre de una sección');
                if ($name === '') throw new MenuBad('Hay una sección sin nombre.');
                $sec = [
                    'id' => $uniq($so['id'] ?? null), 'name' => $name,
                    'description' => self::text($so['description'] ?? '', 200, "La descripción de «{$name}»"),
                    'when' => $m['groups'] ? null : self::whenOf($so['when'] ?? null, $name),
                    'group' => is_string($so['group'] ?? null) && isset($gids[$so['group']]) ? $so['group'] : '',
                    'items' => [],
                ];
                $items = self::list($so['items'] ?? null);
                if (count($items) > self::LIMITS['items']) throw new MenuBad("«{$name}» puede tener hasta " . self::LIMITS['items'] . ' platillos.');
                foreach ($items as $rawItem) {
                    $io = is_array($rawItem) ? $rawItem : [];
                    $iname = self::text($io['name'] ?? '', 80, "El nombre de un platillo de «{$name}»");
                    if ($iname === '') throw new MenuBad("En «{$name}» hay un platillo sin nombre.");
                    $vs = self::list($io['variants'] ?? null);
                    if (count($vs) > self::LIMITS['variants']) throw new MenuBad("«{$iname}» puede tener hasta " . self::LIMITS['variants'] . ' tamaños o variantes.');
                    $variants = [];
                    foreach ($vs as $v) {
                        $vo = is_array($v) ? $v : [];
                        $label = self::text($vo['label'] ?? '', 30, "Una variante de «{$iname}»");
                        $price = self::money($vo['price'] ?? null, "«{$iname}" . ($label !== '' ? ' · ' . $label : '') . '»');
                        if ($label === '') throw new MenuBad("A una variante de «{$iname}» le falta el nombre (por ejemplo «Chico»).");
                        if ($price === null) throw new MenuBad("A la variante «{$label}» de «{$iname}» le falta el precio.");
                        $variants[] = ['label' => $label, 'price' => $price];
                    }
                    $tags = [];
                    foreach (self::list($io['tags'] ?? null) as $t) if (is_string($t) && array_key_exists($t, self::TAGS) && !in_array($t, $tags, true)) $tags[] = $t;
                    $sec['items'][] = [
                        'id' => $uniq($io['id'] ?? null), 'name' => $iname,
                        'description' => self::text($io['description'] ?? '', 400, "La descripción de «{$iname}»"),
                        'price' => $variants ? null : self::money($io['price'] ?? null, "«{$iname}»"),
                        'variants' => $variants,
                        'tags' => $tags,
                        'available' => ($io['available'] ?? true) !== false,
                        'photo' => is_string($io['photo'] ?? null) && preg_match(self::PHOTO_RE, $io['photo']) ? $io['photo'] : null,
                    ];
                    if (++$total > self::LIMITS['total']) throw new MenuBad('El menú puede tener hasta ' . self::LIMITS['total'] . ' platillos en total.');
                }
                $m['sections'][] = $sec;
            }
            $promos = self::list($src['promos'] ?? null);
            if (count($promos) > self::LIMITS['promos']) throw new MenuBad('El menú puede tener hasta ' . self::LIMITS['promos'] . ' promociones.');
            $m['promos'] = [];
            foreach ($promos as $raw) {
                $po = is_array($raw) ? $raw : [];
                $title = self::text($po['title'] ?? '', 80, 'El título de una promoción');
                if ($title === '') throw new MenuBad('Hay una promoción sin título.');
                $m['promos'][] = [
                    'id' => $uniq($po['id'] ?? null), 'title' => $title,
                    'text' => self::text($po['text'] ?? '', 300, "La descripción de «{$title}»"),
                    'price' => self::money($po['price'] ?? null, "la promoción «{$title}»"),
                    'days' => self::daysOf($po['days'] ?? null),
                    'photo' => is_string($po['photo'] ?? null) && preg_match(self::PHOTO_RE, $po['photo']) ? $po['photo'] : null,
                ];
            }
            return ['menu' => $m];
        } catch (MenuBad $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function parse(?string $s): ?array
    {
        if (!$s) return null;
        $v = json_decode($s, true);
        return is_array($v) ? $v : null;
    }

    public static function itemCount(?array $m): int
    {
        $n = 0;
        foreach ($m['sections'] ?? [] as $s) $n += count($s['items'] ?? []);
        return $n;
    }

    /** Fotos que usa el menú (las demás de m/<código>/ se pueden borrar) */
    public static function photoIds(?array $m): array
    {
        $ids = [];
        foreach ([$m['logo'] ?? null, $m['cover'] ?? null] as $p) if ($p) $ids[$p] = true;
        foreach ($m['sections'] ?? [] as $s) foreach ($s['items'] ?? [] as $it) if (!empty($it['photo'])) $ids[$it['photo']] = true;
        foreach ($m['promos'] ?? [] as $p) if (!empty($p['photo'])) $ids[$p['photo']] = true;
        return $ids;
    }

    // ---------- horario (hora de Torreón: UTC−6 todo el año) ----------
    public static function nowMx(): array
    {
        $t = time() - 6 * 3600;
        return ['day' => (int) gmdate('w', $t), 'min' => (int) gmdate('G', $t) * 60 + (int) gmdate('i', $t)];
    }

    private static function toMin(string $t): int { return (int) substr($t, 0, 2) * 60 + (int) substr($t, 3); }

    public static function isOpen(?array $w, ?array $t = null): bool
    {
        if (!$w) return true;
        $t ??= self::nowMx();
        $days = $w['days'] ?? [];
        $inDays = fn ($d) => !$days || in_array($d, $days, true);
        if (empty($w['from'])) return $inDays($t['day']);
        $a = self::toMin($w['from']);
        $b = self::toMin($w['to']);
        if ($a < $b) return $inDays($t['day']) && $t['min'] >= $a && $t['min'] < $b;
        return ($inDays($t['day']) && $t['min'] >= $a) || ($inDays(($t['day'] + 6) % 7) && $t['min'] < $b);   // cruza la medianoche
    }

    public const DAY = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    public const DAY_S = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];

    private static function hhmm(string $t): string { return preg_replace('/^0(\d)/', '$1', $t); }

    public static function daysText(?array $days): string
    {
        if (!$days) return 'Todos los días';
        $week = [1, 2, 3, 4, 5, 6, 0];
        $order = array_values(array_filter($week, fn ($d) => in_array($d, $days, true)));
        $runs = [];
        foreach ($order as $d) {
            $r = count($runs) - 1;
            if ($r >= 0 && array_search($d, $week, true) === array_search(end($runs[$r]), $week, true) + 1) $runs[$r][] = $d;
            else $runs[] = [$d];
        }
        return implode(', ', array_map(fn ($r) => count($r) > 2 ? self::DAY_S[$r[0]] . ' a ' . self::DAY_S[end($r)] : implode(', ', array_map(fn ($d) => self::DAY_S[$d], $r)), $runs));
    }

    public static function whenText(?array $w): string
    {
        if (!$w) return '';
        return implode(' · ', array_filter([!empty($w['days']) ? self::daysText($w['days']) : '', !empty($w['from']) ? self::hhmm($w['from']) . ' a ' . self::hhmm($w['to']) : '']));
    }

    public static function fmtMoney($n, string $currency = 'MXN'): string
    {
        if ($n === null) return '';
        $n = (float) $n;
        $f = new \NumberFormatter('es_MX', \NumberFormatter::CURRENCY);
        $int = floor($n) == $n;
        $f->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $int ? 0 : 2);
        $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
        $out = $f->formatCurrency($n, $currency);
        return str_replace("\u{a0}", ' ', $out ?: ('$' . number_format($n, $int ? 0 : 2)));
    }
}
