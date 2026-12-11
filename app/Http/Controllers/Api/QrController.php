<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Menu;
use App\Support\MenuDescribe;
use App\Support\MenuFromPhoto;
use App\Support\Qr;
use App\Support\Report;
use App\Support\Respond;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** API de los códigos: lista, crear, editar, lotes, papelera y contenido (tarjeta, menú, archivo, Wi-Fi). */
class QrController extends Controller
{
    public function index()
    {
        $rows = DB::select('SELECT q.*, COALESCE(w.n, 0) AS scans7d FROM qrs q
            LEFT JOIN (SELECT code, COUNT(*) AS n FROM scans WHERE at >= ? GROUP BY code) w ON w.code = q.code
            ORDER BY q.created_at DESC, q.seq ASC', [Util::isoAgo(7)]);
        $hist = DB::select('SELECT code, destination, at, `by` FROM (SELECT *, ROW_NUMBER() OVER (PARTITION BY code ORDER BY id DESC) AS rn FROM history) h WHERE rn <= 20 ORDER BY id');
        $byCode = [];
        foreach ($hist as $h) $byCode[$h->code][] = ['destination' => $h->destination, 'at' => $h->at, 'by' => $h->by];
        return Respond::json(array_map(fn ($r) => Qr::toApi($r, $byCode[$r->code] ?? []), $rows));
    }

    public function store(Request $req)
    {
        $b = $this->body($req);
        $raw = trim((string) ($b['destination'] ?? ''));
        $destination = $raw !== '' ? Util::normalizeUrl($raw) : '';
        if ($destination === null) return Respond::error('El destino no es una URL válida.', 400);
        $code = trim((string) ($b['code'] ?? ''));
        if ($code !== '') {
            if (!preg_match(Util::CODE_RE, $code)) return Respond::error('El código solo puede tener letras, números, - y _ (2 a 40 caracteres).', 400);
            if (Qr::codeTaken($code)) return Respond::error('Ese código ya está en uso (o está en la papelera).', 409);
        } else $code = Qr::uniqueCode();
        $t = Util::now();
        $client = is_string($b['clientId'] ?? null) ? DB::table('clients')->where('id', $b['clientId'])->value('id') : null;
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 120) ?: $code;
        DB::transaction(function () use ($code, $name, $destination, $t, $client) {
            DB::table('qrs')->insert(['code' => $code, 'name' => $name, 'destination' => $destination, 'kind' => $destination ? 'url' : 'empty', 'created_at' => $t, 'updated_at' => $t, 'client_id' => $client]);
            Qr::history($code, $destination ?: '(sin contenido)', $t, 'admin');
        });
        Activity::log($req, 'admin', 'crear', $code, $name);
        return Respond::json(Qr::load($code), 201);
    }

    /** Crear un lote de QR vacíos para imprimir */
    public function batch(Request $req)
    {
        $b = $this->body($req);
        $count = is_numeric($b['count'] ?? null) ? (int) floor((float) $b['count']) : 0;
        if (!($count >= 1 && $count <= Qr::MAX_BATCH)) return Respond::error('La cantidad debe estar entre 1 y ' . Qr::MAX_BATCH . '.', 400);
        $batch = mb_substr(trim((string) ($b['name'] ?? '')), 0, 60) ?: 'Lote ' . gmdate('j/n/Y', time() - 6 * 3600);
        if (DB::table('qrs')->where('batch', $batch)->exists()) return Respond::error('Ya existe un lote con ese nombre.', 409);
        $t = Util::now();
        $codes = [];
        while (count($codes) < $count) $codes[Util::randomCode()] = true;
        $taken = [];
        foreach (Util::chunks(array_keys($codes)) as $chunk) {
            foreach (['qrs', 'trash'] as $tb) foreach (DB::table($tb)->whereIn('code', $chunk)->pluck('code') as $c) $taken[$c] = true;
        }
        $final = array_values(array_filter(array_keys($codes), fn ($c) => !isset($taken[$c])));
        while (count($final) < $count) { $c = Util::randomCode(); if (!in_array($c, $final, true) && !isset($taken[$c]) && !Qr::codeTaken($c)) $final[] = $c; }
        $names = is_array($b['names'] ?? null) ? array_values($b['names']) : [];   // opcional: un nombre por código
        $pad = strlen((string) $count);
        $rows = [];
        foreach ($final as $i => $code) {
            $name = mb_substr(trim((string) ($names[$i] ?? '')), 0, 120) ?: "{$batch} · " . str_pad((string) ($i + 1), $pad, '0', STR_PAD_LEFT);
            $rows[] = ['code' => $code, 'name' => $name, 'destination' => '', 'kind' => 'empty', 'batch' => $batch, 'created_at' => $t, 'updated_at' => $t];
        }
        DB::transaction(function () use ($rows) { foreach (array_chunk($rows, 200) as $ch) DB::table('qrs')->insert($ch); });
        Activity::log($req, 'admin', 'lote', null, "Lote «{$batch}» con " . count($final) . ' códigos');
        return Respond::json(['batch' => $batch, 'count' => count($final), 'codes' => $final], 201);
    }

    public function destroyBatch(Request $req, string $batch)
    {
        $batch = rawurldecode($batch);
        $rows = Qr::moveToTrash(DB::table('qrs')->where('batch', $batch)->pluck('code')->all());
        Activity::log($req, 'admin', 'papelera', null, "Lote «{$batch}» (" . count($rows) . ' códigos)');
        return Respond::json(['ok' => true, 'deleted' => count($rows), 'trashed' => count($rows)]);
    }

    /** Eliminar varios códigos a la vez (selección del panel) */
    public function destroyMany(Request $req)
    {
        $b = $this->body($req);
        $raw = is_array($b['codes'] ?? null) ? $b['codes'] : [];
        $codes = $this->validCodes($raw, PHP_INT_MAX);
        if (!$codes) return Respond::error('No elegiste ningún código.', 400);
        if (count($codes) > Qr::MAX_BATCH) return Respond::error('Puedes eliminar hasta ' . Qr::MAX_BATCH . ' códigos a la vez.', 400);
        $rows = Qr::moveToTrash($codes);
        $n = count($rows);
        $names = array_map(fn ($r) => $r->name, array_slice($rows, 0, 8));
        Activity::log($req, 'admin', 'papelera', $n === 1 ? $rows[0]->code : null, $n === 1 ? $rows[0]->name : "{$n} códigos: " . implode(', ', $names) . ($n > 8 ? '…' : ''));
        return Respond::json(['ok' => true, 'deleted' => $n, 'trashed' => $n]);
    }

    public function update(Request $req, string $code)
    {
        $cur = Qr::row($code);
        if (!$cur) return Respond::error('No existe.', 404);
        $b = $this->body($req);
        $changes = [];
        if (array_key_exists('destination', $b)) {
            $err = Qr::saveUrl($cur, $b['destination'], 'admin');
            if ($err) return Respond::error($err, 400);
            $changes[] = 'Enlace: ' . Util::normalizeUrl($b['destination']);
            $cur = Qr::row($code);
        }
        if (!empty($b['clear'])) { Qr::clearContent($cur, 'admin'); $changes[] = 'Lo dejó sin contenido'; $cur = Qr::row($code); }
        $t = Util::now();
        $set = [];
        $extra = [];
        if (array_key_exists('clientId', $b)) {
            if ($b['clientId'] === null) { $set['client_id'] = null; $changes[] = 'Sin cliente'; }
            else {
                $cl = is_string($b['clientId']) ? DB::table('clients')->select('id', 'name')->where('id', $b['clientId'])->first() : null;
                if (!$cl) return Respond::error('Ese cliente no existe.', 404);
                $set['client_id'] = $cl->id;
                $changes[] = "Cliente: {$cl->name}";
            }
        }
        if (array_key_exists('name', $b) && trim((string) $b['name']) !== $cur->name) $changes[] = 'Nombre: ' . mb_substr(trim((string) $b['name']), 0, 120);
        if (array_key_exists('active', $b)) $changes[] = $b['active'] ? 'Activado' : 'Pausado';
        if (array_key_exists('fg', $b) || array_key_exists('bg', $b) || array_key_exists('logo', $b)) $changes[] = 'Diseño del QR';
        if (!empty($b['newEditPw'])) $changes[] = 'Contraseña nueva para el cliente';
        if (array_key_exists('perms', $b)) $changes[] = !empty($b['applyToBatch']) ? "Permisos del cliente (todo el lote «{$cur->batch}»)" : 'Permisos del cliente';
        if (array_key_exists('nfcWritten', $b)) $changes[] = $b['nfcWritten'] ? 'Chip NFC marcado como grabado' : 'Chip NFC marcado como no grabado';
        if (!empty($b['resetScans'])) $changes[] = 'Contador de lecturas reiniciado';
        if (array_key_exists('name', $b)) $set['name'] = mb_substr(trim((string) $b['name']), 0, 120) ?: $code;
        if (array_key_exists('active', $b)) $set['active'] = $b['active'] ? 1 : 0;
        foreach (['fg', 'bg'] as $k) {
            if (array_key_exists($k, $b)) {
                if (!is_string($b[$k]) || !preg_match(Util::COLOR_RE, $b[$k])) return Respond::error('Color no válido.', 400);
                $set[$k] = $b[$k];
            }
        }
        if (array_key_exists('logo', $b)) {
            if ($b['logo'] !== null && (!is_string($b['logo']) || !preg_match(Util::LOGO_RE, $b['logo']) || strlen($b['logo']) > Qr::MAX_LOGO)) return Respond::error('El logo debe ser una imagen PNG, JPG o WebP pequeña.', 400);
            $set['logo'] = $b['logo'];
        }
        if (array_key_exists('perms', $b)) {
            if (!is_array($b['perms'])) return Respond::error('Permisos inválidos.', 400);
            $pj = Util::json(Qr::sanitizePerms($b['perms'], Qr::perms($cur)));
            $set['perms'] = $pj;
            if (!empty($b['applyToBatch']) && $cur->batch) $extra[] = fn () => DB::table('qrs')->where('batch', $cur->batch)->update(['perms' => $pj]);
        }
        if (array_key_exists('nfcWritten', $b)) $set['nfc_at'] = $b['nfcWritten'] ? $t : null;
        if (!empty($b['resetScans'])) {
            $set['scans'] = 0;
            $set['last_scan_at'] = null;
            $extra[] = fn () => DB::table('scans')->where('code', $code)->delete();
        }
        $set['updated_at'] = $t;
        DB::transaction(function () use ($code, $set, $extra) {
            DB::table('qrs')->where('code', $code)->update($set);
            foreach ($extra as $f) $f();
        });
        if ($changes) Activity::log($req, 'admin', 'editar', $code, implode(' · ', array_unique($changes)));
        return Respond::json(Qr::load($code));
    }

    /** A la papelera (se puede restaurar 30 días) */
    public function destroy(Request $req, string $code)
    {
        $cur = Qr::row($code);
        if (!$cur) return Respond::error('No existe.', 404);
        Qr::moveToTrash([$code]);
        Activity::log($req, 'admin', 'papelera', $code, $cur->name);
        return Respond::json(['ok' => true, 'trashed' => 1]);
    }

    public function stats(Request $req, string $code)
    {
        $tz = max(-840, min(840, (int) $req->query('tz', '0')));
        $since = Util::isoAgo(30);
        $mx = Report::mxSql('at', $tz);
        $q = fn ($sql, ...$a) => array_map(fn ($r) => (array) $r, DB::select($sql, $a));
        return Respond::json([
            'days' => $q("SELECT DATE_FORMAT({$mx}, '%Y-%m-%d') AS day, COUNT(*) AS n FROM scans WHERE code = ? AND at >= ? GROUP BY day ORDER BY day", $code, $since),
            'countries' => $q("SELECT COALESCE(country, '??') AS k, COUNT(*) AS n FROM scans WHERE code = ? GROUP BY k ORDER BY n DESC LIMIT 8", $code),
            'devices' => $q('SELECT device AS k, COUNT(*) AS n FROM scans WHERE code = ? GROUP BY k ORDER BY n DESC', $code),
            'os' => $q('SELECT os AS k, COUNT(*) AS n FROM scans WHERE code = ? GROUP BY k ORDER BY n DESC', $code),
            'sources' => $q("SELECT COALESCE(source, 'qr') AS k, COUNT(*) AS n FROM scans WHERE code = ? GROUP BY k ORDER BY n DESC", $code),
        ]);
    }

    // ---------- tarjeta ----------
    public function card(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $b = $this->body($req);
        $err = Qr::saveCard($qr, $b, 'admin');
        if ($err) return Respond::error($err, 400);
        Activity::log($req, 'admin', 'contenido', $code, 'Tarjeta: ' . mb_substr((string) ($b['name'] ?? ''), 0, 80));
        return Respond::json(Qr::load($code));
    }

    public function cardImage(Request $req, string $code, string $which)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $field = $which === 'cover' ? 'coverKey' : 'photoKey';
        if ($req->method() === 'DELETE') { Qr::removeCardImage($qr, $field); return Respond::json(Qr::load($code)); }
        $err = Qr::saveCardImage($qr, $req->file('photo'), $field);
        return $err ? Respond::error($err, 400) : Respond::json(Qr::load($code));
    }

    // ---------- menú ----------
    public function menu(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        if ($req->method() === 'GET') return Respond::json(['menu' => Menu::parse($qr->menu)]);
        $b = $this->body($req);
        $err = Qr::saveMenu($qr, $b, 'admin');
        if ($err) return Respond::error($err, 400);
        Activity::log($req, 'admin', 'contenido', $code, 'Menú: ' . mb_substr((string) ($b['name'] ?? ''), 0, 80));
        return Respond::json(Qr::load($code));
    }

    public function menuAvailable(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $r = Qr::setItemAvailable($qr, $this->body($req));
        if (isset($r['error'])) return Respond::error($r['error'], !empty($r['missing']) ? 409 : 400);
        Activity::log($req, 'admin', 'agotado', $code, $r['detail']);
        return Respond::json(['ok' => true]);
    }

    public function menuPhoto(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $r = Qr::saveMenuPhoto($qr, $req->file('photo'));
        return Respond::json($r, isset($r['error']) ? 400 : 200);
    }

    /** Menú desde foto: devuelve un borrador para revisar en el editor (no guarda nada) */
    public function menuFromPhoto(Request $req, string $code, MenuFromPhoto $reader)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        return $reader->handle($req, $qr, 'admin');
    }

    /** «Escribir con IA»: propone la descripción de un platillo (no guarda nada) */
    public function menuDescribe(Request $req, string $code, MenuDescribe $writer)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        return $writer->handle($req, $qr, 'admin');
    }

    // ---------- archivo y Wi-Fi ----------
    public function file(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $f = $req->file('file');
        $err = Qr::saveFile($qr, $f, 'admin');
        if ($err) return Respond::error($err, 400);
        Activity::log($req, 'admin', 'contenido', $code, 'Archivo: ' . Util::cleanName($f?->getClientOriginalName()));
        return Respond::json(Qr::load($code));
    }

    public function wifi(Request $req, string $code)
    {
        $qr = Qr::row($code);
        if (!$qr) return Respond::error('No existe.', 404);
        $b = $this->body($req);
        $err = Qr::saveWifi($qr, $b, 'admin');
        if ($err) return Respond::error($err, 400);
        Activity::log($req, 'admin', 'contenido', $code, 'Wi-Fi: ' . mb_substr((string) ($b['ssid'] ?? ''), 0, 40));
        return Respond::json(Qr::load($code));
    }
}
