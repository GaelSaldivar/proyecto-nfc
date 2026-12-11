<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Operaciones sobre los códigos: contenido, archivos, papelera, lecturas y permisos del dueño. */
class Qr
{
    public const MAX_FILE_MB = 20;
    public const MAX_BATCH = 500;
    public const TRASH_DAYS = 30;
    public const MAX_LOGO = 120000;
    public const MENU_PHOTOS_PER_DAY = 300;

    public const PERM_KEYS = ['access', 'kind', 'link', 'file', 'card', 'menu', 'wifi', 'stats', 'password'];
    public const PERM_DEFAULT = ['access' => true, 'kind' => true, 'link' => true, 'file' => true, 'card' => true, 'menu' => true, 'wifi' => true, 'stats' => false, 'password' => true];
    public const KIND_TAB = ['url' => 'enlace', 'file' => 'archivo', 'card' => 'tarjeta', 'menu' => 'menu', 'wifi' => 'wifi'];
    public const TAB_PERM = ['enlace' => 'link', 'archivo' => 'file', 'tarjeta' => 'card', 'menu' => 'menu', 'wifi' => 'wifi'];
    public const ACTION_TAB = ['/enlace' => 'enlace', '/archivo' => 'archivo', '/tarjeta' => 'tarjeta', '/menu' => 'menu', '/menu/photo' => 'menu', '/menu/from-photo' => 'menu', '/menu/describe' => 'menu', '/menu/disponible' => 'menu', '/wifi' => 'wifi'];
    // Columnas del plan unidas a la fila del código (para saber si está suspendido)
    public const PLAN_COLS = 'p.next_due AS plan_next_due, p.grace_days AS plan_grace, p.auto_suspend AS plan_auto, p.active AS plan_active';

    // ---------- permisos del dueño ----------
    public static function perms($qr): array
    {
        $src = [];
        $raw = is_object($qr) ? ($qr->perms ?? null) : ($qr['perms'] ?? null);
        if ($raw) { $v = json_decode($raw, true); if (is_array($v)) $src = $v; }
        $out = [];
        foreach (self::PERM_KEYS as $k) $out[$k] = is_bool($src[$k] ?? null) ? $src[$k] : self::PERM_DEFAULT[$k];
        return $out;
    }

    public static function sanitizePerms($src, array $base): array
    {
        $out = [];
        foreach (self::PERM_KEYS as $k) $out[$k] = is_bool($src[$k] ?? null) ? $src[$k] : $base[$k];
        return $out;
    }

    /** Pestañas que puede usar el dueño */
    public static function clientTabs(object $qr, array $perms): array
    {
        $own = self::KIND_TAB[$qr->kind] ?? null;
        return array_values(array_filter(array_keys(self::TAB_PERM), fn ($t) => $perms[self::TAB_PERM[$t]] && ($perms['kind'] || !$own || $own === $t)));
    }

    public static function fileUrl(object $qr): string
    {
        return "/f/{$qr->code}/" . Util::encodeURIComponent($qr->file_name ?: 'archivo');
    }

    // ---------- lectura para la API ----------
    public static function toApi(object $r, array $history = []): array
    {
        $card = Card::parse($r->card ?? null);
        $menu = Menu::parse($r->menu ?? null);
        return [
            'code' => $r->code, 'name' => $r->name, 'kind' => $r->kind ?: 'url', 'destination' => $r->destination, 'active' => (bool) $r->active,
            'scans' => (int) $r->scans, 'scans7d' => (int) ($r->scans7d ?? 0), 'lastScanAt' => $r->last_scan_at, 'createdAt' => $r->created_at, 'updatedAt' => $r->updated_at,
            'fg' => $r->fg ?: '#000000', 'bg' => $r->bg ?: '#ffffff', 'logo' => $r->logo ?: null,
            'fileName' => $r->file_name ?: null, 'fileType' => $r->file_type ?: null, 'fileSize' => $r->file_size ?: null, 'fileUrl' => $r->kind === 'file' ? self::fileUrl($r) : null,
            'batch' => $r->batch ?: null, 'seq' => isset($r->seq) ? (int) $r->seq : null, 'nfcAt' => $r->nfc_at ?: null,
            'card' => $card, 'cardPhotoUrl' => Card::imgUrl($r->code, $card['photoKey'] ?? null), 'cardCoverUrl' => Card::imgUrl($r->code, $card['coverKey'] ?? null),
            'perms' => self::perms($r), 'clientId' => $r->client_id ?: null, 'planId' => $r->plan_id ?: null, 'wifi' => Wifi::parse($r->wifi ?? null),
            // del menú solo va un resumen (el menú completo se pide aparte al abrir el editor)
            'menu' => $menu ? ['name' => $menu['name'] ?? '', 'mode' => $menu['mode'] ?? 'menu', 'items' => Menu::itemCount($menu), 'sections' => count($menu['sections'] ?? []),
                'logoUrl' => !empty($menu['logo']) ? "/m/{$r->code}/{$menu['logo']}" : null] : null,
            'history' => $history,
        ];
    }

    public static function row(string $code): ?object
    {
        return DB::table('qrs')->where('code', $code)->first();
    }

    public static function load(string $code): ?array
    {
        $qr = DB::selectOne('SELECT q.*, (SELECT COUNT(*) FROM scans s WHERE s.code = q.code AND s.at >= ?) AS scans7d FROM qrs q WHERE q.code = ?', [Util::isoAgo(7), $code]);
        if (!$qr) return null;
        $hist = DB::table('history')->select('destination', 'at', 'by')->where('code', $code)->orderByDesc('id')->limit(20)->get()->reverse()->values()
            ->map(fn ($h) => ['destination' => $h->destination, 'at' => $h->at, 'by' => $h->by])->all();
        return self::toApi($qr, $hist);
    }

    public static function codeTaken(string $code): bool
    {
        return DB::table('qrs')->where('code', $code)->exists() || DB::table('trash')->where('code', $code)->exists();
    }

    public static function uniqueCode(): string
    {
        do { $code = Util::randomCode(); } while (self::codeTaken($code));
        return $code;
    }

    public static function history(string $code, string $destination, string $at, string $by): void
    {
        DB::table('history')->insert(['code' => $code, 'destination' => $destination, 'at' => $at, 'by' => $by]);
    }

    // ---------- papelera (30 días) ----------
    public static function moveToTrash(array $codes): array
    {
        $rows = [];
        foreach (Util::chunks($codes) as $chunk) foreach (DB::table('qrs')->whereIn('code', $chunk)->get() as $r) $rows[] = $r;
        $t = Util::now();
        foreach ($rows as $r) {
            DB::transaction(function () use ($r, $t) {
                $data = (array) $r;
                $data = ['_rowid' => $data['seq']] + $data;
                unset($data['seq']);
                DB::table('trash')->upsert([[
                    'code' => $r->code, 'name' => $r->name, 'kind' => $r->kind, 'batch' => $r->batch ?: null, 'client_id' => $r->client_id ?: null,
                    'scans' => (int) $r->scans, 'data' => Util::json($data), 'deleted_at' => $t,
                ]], ['code'], ['name', 'kind', 'batch', 'client_id', 'scans', 'data', 'deleted_at']);
                DB::table('qrs')->where('code', $r->code)->delete();
            });
        }
        return $rows;
    }

    public static function restoreFromTrash(array $codes): array
    {
        $out = ['restored' => [], 'skipped' => []];
        $clients = array_flip(DB::table('clients')->pluck('id')->all());
        $plans = array_flip(DB::table('plans')->pluck('id')->all());
        $cols = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('qrs'));
        foreach (Util::chunks($codes) as $chunk) {
            $results = DB::table('trash')->select('code', 'data')->whereIn('code', $chunk)->get();
            if ($results->isEmpty()) continue;
            $live = array_flip(DB::table('qrs')->whereIn('code', $results->pluck('code')->all())->pluck('code')->all());
            foreach ($results as $tr) {
                if (isset($live[$tr->code])) { $out['skipped'][] = $tr->code; continue; }
                $row = json_decode($tr->data, true) ?: [];
                $rid = $row['_rowid'] ?? null;
                unset($row['_rowid'], $row['seq']);
                if (!empty($row['client_id']) && !isset($clients[$row['client_id']])) $row['client_id'] = null;
                if (!empty($row['plan_id']) && !isset($plans[$row['plan_id']])) $row['plan_id'] = null;
                $row = array_filter($row, fn ($k) => preg_match('/^[a-z_]+$/', $k) && isset($cols[$k]), ARRAY_FILTER_USE_KEY);
                // conserva su lugar en el orden de creación
                if (is_int($rid) && !DB::table('qrs')->where('seq', $rid)->exists()) $row['seq'] = $rid;
                DB::transaction(function () use ($row, $tr) {
                    DB::table('qrs')->insert($row);
                    DB::table('trash')->where('code', $tr->code)->delete();
                });
                $out['restored'][] = $row['code'];
            }
        }
        return $out;
    }

    /** Borra para siempre: la fila, su historial, sus lecturas y sus archivos */
    public static function purgeTrash(array $codes): int
    {
        $rows = [];
        foreach (Util::chunks($codes) as $chunk) foreach (DB::table('trash')->select('code', 'data')->whereIn('code', $chunk)->get() as $r) $rows[] = $r;
        foreach ($rows as $r) {
            DB::transaction(function () use ($r) {
                DB::table('history')->where('code', $r->code)->delete();
                DB::table('scans')->where('code', $r->code)->delete();
                DB::table('trash')->where('code', $r->code)->delete();
            });
        }
        foreach ($rows as $r) {
            try { self::deleteStoredFiles((object) (json_decode($r->data, true) ?: ['code' => $r->code])); } catch (\Throwable $e) { report($e); }
        }
        return count($rows);
    }

    public static function deleteStoredFiles(object $row): void
    {
        if (!empty($row->file_key)) Files::delete($row->file_key);
        $cd = Card::parse($row->card ?? null);
        foreach ([$cd['photoKey'] ?? null, $cd['coverKey'] ?? null] as $k) if ($k) Files::delete($k);
        if (!empty($row->menu)) self::cleanMenuPhotos($row->code, [], true);
    }

    // ---------- contenido ----------
    public static function saveFile(object $qr, $file, string $by): ?string
    {
        if (!$file instanceof UploadedFile || !$file->isValid() || !$file->getSize()) return 'Elige un archivo.';
        if ($file->getSize() > self::MAX_FILE_MB * 1048576) return 'El archivo pesa más de ' . self::MAX_FILE_MB . ' MB.';
        $bytes = file_get_contents($file->getRealPath());
        $type = Util::sniffType($bytes);   // se mira el contenido real, no la extensión
        if (!$type) return 'Solo se admiten archivos PDF, PNG, JPG o WebP.';
        if ($type !== 'application/pdf') $bytes = ImageMeta::strip($bytes, $type);   // sin ubicación GPS ni datos del teléfono
        $name = Util::cleanName($file->getClientOriginalName());
        $key = "f/{$qr->code}/" . Util::randomString(16);
        Files::put($key, $bytes, ['type' => $type, 'name' => $name]);
        $t = Util::now();
        DB::transaction(function () use ($qr, $key, $name, $type, $bytes, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'file', 'destination' => '', 'file_key' => $key, 'file_name' => $name, 'file_type' => $type, 'file_size' => strlen($bytes), 'updated_at' => $t]);
            self::history($qr->code, "Archivo: {$name}", $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
        return null;
    }

    private const NO_FILE = ['file_key' => null, 'file_name' => null, 'file_type' => null, 'file_size' => null];

    public static function saveUrl(object $qr, $rawUrl, string $by): ?string
    {
        $d = Util::normalizeUrl($rawUrl);
        if (!$d) return 'El enlace no es válido.';
        $t = Util::now();
        DB::transaction(function () use ($qr, $d, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'url', 'destination' => $d, 'updated_at' => $t] + self::NO_FILE);
            if ($d !== $qr->destination || $qr->kind !== 'url') self::history($qr->code, $d, $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
        return null;
    }

    public static function clearContent(object $qr, string $by): void
    {
        $t = Util::now();
        DB::transaction(function () use ($qr, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'empty', 'destination' => '', 'updated_at' => $t] + self::NO_FILE);
            self::history($qr->code, '(sin contenido)', $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
    }

    public static function saveCard(object $qr, $raw, string $by): ?string
    {
        $prev = Card::parse($qr->card);
        $raw = is_array($raw) ? $raw : [];
        $r = Card::sanitize(array_merge($raw, ['photoKey' => $prev['photoKey'] ?? null, 'coverKey' => $prev['coverKey'] ?? null]));
        if (isset($r['error'])) return $r['error'];
        $card = $r['card'];
        $t = Util::now();
        DB::transaction(function () use ($qr, $card, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'card', 'card' => Util::json($card), 'destination' => '', 'updated_at' => $t] + self::NO_FILE);
            self::history($qr->code, "Tarjeta: {$card['name']}", $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
        return null;
    }

    /** Foto o logo (photoKey) y portada (coverKey) de la tarjeta. Máx. 3 MB (el navegador ya las reduce). */
    public static function saveCardImage(object $qr, $file, string $field = 'photoKey'): ?string
    {
        $card = Card::parse($qr->card);
        if (!$card) return 'Primero guarda los datos de la tarjeta.';
        if (!$file instanceof UploadedFile || !$file->isValid() || !$file->getSize()) return 'Elige una imagen.';
        if ($file->getSize() > 3 * 1048576) return 'La imagen pesa más de 3 MB.';
        $bytes = file_get_contents($file->getRealPath());
        $type = Util::sniffType($bytes);
        if (!$type || $type === 'application/pdf') return 'La imagen debe ser PNG, JPG o WebP.';
        $key = "p/{$qr->code}/" . Util::randomString(12);
        Files::put($key, ImageMeta::strip($bytes, $type), ['type' => $type]);
        $old = $card[$field] ?? null;
        $card[$field] = $key;
        DB::table('qrs')->where('code', $qr->code)->update(['card' => Util::json($card), 'updated_at' => Util::now()]);
        if ($old) Files::delete($old);
        return null;
    }

    public static function removeCardImage(object $qr, string $field = 'photoKey'): void
    {
        $card = Card::parse($qr->card);
        if (empty($card[$field])) return;
        $old = $card[$field];
        unset($card[$field]);
        DB::table('qrs')->where('code', $qr->code)->update(['card' => Util::json($card), 'updated_at' => Util::now()]);
        Files::delete($old);
    }

    public static function saveMenu(object $qr, $raw, string $by): ?string
    {
        $r = Menu::sanitize($raw);
        if (isset($r['error'])) return $r['error'];
        $menu = $r['menu'];
        $t = Util::now();
        DB::transaction(function () use ($qr, $menu, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'menu', 'menu' => Util::json($menu), 'destination' => '', 'updated_at' => $t] + self::NO_FILE);
            self::history($qr->code, "Menú: {$menu['name']} (" . Menu::itemCount($menu) . ' platillos)', $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
        $keep = Menu::photoIds($menu);
        $code = $qr->code;
        app()->terminating(function () use ($code, $keep) {
            try { self::cleanMenuPhotos($code, $keep); } catch (\Throwable $e) { report($e); }
        });
        return null;
    }

    /** Agotado / disponible de un platillo, sin guardar todo el menú */
    public static function setItemAvailable(object $qr, $body): array
    {
        $menu = Menu::parse($qr->menu);
        if (!$menu) return ['error' => 'Este código no tiene menú.'];
        $id = (string) (is_array($body) ? ($body['id'] ?? '') : '');
        foreach ($menu['sections'] as &$s) {
            foreach ($s['items'] as &$it) {
                if ($it['id'] === $id) {
                    $it['available'] = ($body['available'] ?? true) !== false;
                    $detail = "«{$it['name']}» " . ($it['available'] ? 'disponible' : 'agotado');
                    unset($it, $s);
                    DB::table('qrs')->where('code', $qr->code)->update(['menu' => Util::json($menu), 'updated_at' => Util::now()]);
                    return ['detail' => $detail];
                }
            }
            unset($it);
        }
        unset($s);
        return ['error' => 'Ese platillo todavía no está guardado.', 'missing' => true];
    }

    public static function saveWifi(object $qr, $raw, string $by): ?string
    {
        $r = Wifi::sanitize($raw ?: []);
        if (isset($r['error'])) return $r['error'];
        $wifi = $r['wifi'];
        $t = Util::now();
        DB::transaction(function () use ($qr, $wifi, $t, $by) {
            DB::table('qrs')->where('code', $qr->code)->update(['kind' => 'wifi', 'wifi' => Util::json($wifi), 'destination' => '', 'updated_at' => $t] + self::NO_FILE);
            self::history($qr->code, "Wi-Fi: {$wifi['ssid']}", $t, $by);
        });
        if ($qr->file_key) Files::delete($qr->file_key);
        return null;
    }

    /** Foto del menú (portada, logo o platillo). Devuelve ['id' => …] o ['error' => …]. */
    public static function saveMenuPhoto(object $qr, $file, bool $byClient = false): array
    {
        if (!$file instanceof UploadedFile || !$file->isValid() || !$file->getSize()) return ['error' => 'Elige una imagen.'];
        if ($byClient) {
            $n = Limits::increment("mphoto:{$qr->code}:" . substr(Util::now(), 0, 10));
            if ($n > self::MENU_PHOTOS_PER_DAY) return ['error' => 'Llegaste al máximo de ' . self::MENU_PHOTOS_PER_DAY . ' fotos por día. Inténtalo mañana.'];
        }
        if ($file->getSize() > 3 * 1048576) return ['error' => 'La imagen pesa más de 3 MB.'];
        $bytes = file_get_contents($file->getRealPath());
        $type = Util::sniffType($bytes);
        if (!$type || $type === 'application/pdf') return ['error' => 'La imagen debe ser PNG, JPG o WebP.'];
        $id = Util::randomString(16, Util::ID_ALPHABET);
        Files::put("m/{$qr->code}/{$id}", ImageMeta::strip($bytes, $type), ['type' => $type, 't' => Util::ms()]);
        return ['id' => $id];
    }

    /** Borra las fotos que ya no usa el menú (las recién subidas se respetan 6 horas: pueden estar en un cambio sin guardar) */
    public static function cleanMenuPhotos(string $code, array $keep, bool $all = false): void
    {
        foreach (Files::list("m/{$code}/") as $f) {
            $parts = explode('/', $f->key);
            $id = end($parts);
            if ($all || (!isset($keep[$id]) && Util::ms() - (int) ($f->t ?? 0) > 6 * 3600000)) Files::delete($f->key);
        }
    }

    // ---------- lecturas ----------
    /**
     * Registra una lectura real. Se ignoran robots, tus propias pruebas y las repeticiones:
     * como máximo 1 por minuto por IP y código, y 30 por minuto por IP.
     */
    public static function recordScan(Request $req, string $code, string $source = 'qr'): void
    {
        if ($req->method() !== 'GET') return;
        $ua = (string) $req->userAgent();
        if ($ua === '' || preg_match(Util::BOT_RE, $ua)) return;
        $ip = Util::clientIp($req);
        if (!Limits::allow('SCAN_LIMITER', "{$ip}:{$code}") || !Limits::allow('SCAN_IP_LIMITER', $ip)) return;
        if (AdminSession::isAdmin($req)) return;
        $d = Util::parseDevice($ua);
        $t = Util::now();
        DB::transaction(function () use ($code, $t, $req, $d, $source) {
            DB::table('qrs')->where('code', $code)->update(['scans' => DB::raw('scans + 1'), 'last_scan_at' => $t]);
            DB::table('scans')->insert(['code' => $code, 'at' => $t, 'country' => Util::country($req), 'city' => Util::city($req), 'device' => $d['device'], 'os' => $d['os'], 'source' => $source]);
        });
    }

    /** Estadísticas que ve el dueño (días con hora de México) */
    public static function clientStats(object $qr): array
    {
        $since = Util::isoAgo(30);
        $mx = Report::mxSql();
        $days = DB::select("SELECT DATE_FORMAT({$mx}, '%Y-%m-%d') AS day, COUNT(*) AS n FROM scans WHERE code = ? AND at >= ? GROUP BY day ORDER BY day", [$qr->code, $since]);
        $sources = DB::select("SELECT COALESCE(source, 'qr') AS k, COUNT(*) AS n FROM scans WHERE code = ? GROUP BY k", [$qr->code]);
        $w = DB::table('scans')->where('code', $qr->code)->where('at', '>=', Util::isoAgo(7))->count();
        return ['total' => (int) $qr->scans, 'week' => $w, 'last' => $qr->last_scan_at,
            'days' => array_map(fn ($r) => ['day' => $r->day, 'n' => (int) $r->n], $days),
            'sources' => array_map(fn ($r) => ['k' => $r->k, 'n' => (int) $r->n], $sources)];
    }

    // ---------- diseños de placas ----------
    public static function designApi(object $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'w' => Util::num($r->w_mm), 'h' => Util::num($r->h_mm), 'box' => ['x' => Util::num($r->box_x), 'y' => Util::num($r->box_y), 's' => Util::num($r->box_s)],
            'type' => $r->img_type, 'imgW' => $r->img_w, 'imgH' => $r->img_h, 'url' => "/api/designs/{$r->id}/image"];
    }

    /** Valida el nombre y el recuadro del QR (en mm, dentro de la placa de 100 × 150) */
    public static function designFields(array $src): array
    {
        $name = mb_substr(trim((string) ($src['name'] ?? '')), 0, 60);
        if ($name === '') return ['error' => 'Escribe un nombre para el diseño.'];
        $n = fn ($k) => is_numeric($src[$k] ?? null) ? (float) $src[$k] : NAN;
        $w = 100; $h = 150;
        $x = $n('box_x'); $y = $n('box_y'); $s = $n('box_s');
        if (is_nan($x) || is_nan($y) || is_nan($s) || $s < 15 || $x < 0 || $y < 0 || $x + $s > $w + .5 || $y + $s > $h + .5)
            return ['error' => 'El recuadro del QR no es válido: debe medir al menos 1.5 cm y quedar dentro de la placa.'];
        $iw = is_numeric($src['img_w'] ?? null) ? (int) floor((float) $src['img_w']) : 0;
        $ih = is_numeric($src['img_h'] ?? null) ? (int) floor((float) $src['img_h']) : 0;
        return ['name' => $name, 'w_mm' => $w, 'h_mm' => $h, 'box_x' => round($x, 2), 'box_y' => round($y, 2), 'box_s' => round($s, 2),
            'img_w' => $iw > 0 ? $iw : null, 'img_h' => $ih > 0 ? $ih : null];
    }
}
