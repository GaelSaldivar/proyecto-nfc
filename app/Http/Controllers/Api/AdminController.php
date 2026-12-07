<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\AdminSession;
use App\Support\Backup;
use App\Support\Crypto;
use App\Support\Files;
use App\Support\Limits;
use App\Support\Maps;
use App\Support\Qr;
use App\Support\Report;
use App\Support\Respond;
use App\Support\Tasks;
use App\Support\Util;
use App\Views\Html;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Panel: página principal, configuración, sesiones, papelera, actividad, respaldos, reportes y diseños de placas. */
class AdminController extends Controller
{
    /** El panel (una sola página) */
    public function panel()
    {
        $html = file_get_contents(resource_path('qr/panel.html'));
        return Respond::html(str_replace('<!--HEAD-->', Html::head(), $html));
    }

    public function config()
    {
        return Respond::json(['baseUrl' => config('qr.base_url'), 'stats' => true, 'files' => true, 'batches' => true, 'nfc' => true, 'sessions' => true, 'reviews' => true, 'menus' => true,
            'clients' => true, 'trash' => true, 'activity' => true, 'backups' => true, 'wifi' => true, 'reports' => true, 'billing' => true, 'inventory' => true, 'portal' => true, 'assistant' => \App\Support\Assistant::enabled(),
            'trashDays' => Qr::TRASH_DAYS, 'maxFileMb' => Qr::MAX_FILE_MB, 'user' => config('qr.admin_user'),
            'vendor' => ['qrcode' => config('qr.vendor.qrcode'), 'jspdf' => config('qr.vendor.jspdf'), 'menuEditor' => Html::version('menu-editor.js')]]);
    }

    /** Generador de enlaces de reseña de Google Maps */
    public function reviewLink(Request $req)
    {
        if (!Limits::allow('AUTH_LIMITER', 'maps:' . Util::clientIp($req))) return Respond::error('Demasiadas consultas seguidas. Espera un minuto.', 429);
        $r = Maps::resolvePlace($this->body($req)['url'] ?? null);
        return Respond::json($r, isset($r['error']) ? 400 : 200);
    }

    // ---------- sesiones abiertas ----------
    public function sessions(Request $req)
    {
        $me = AdminSession::get($req);
        $t = Util::ms();
        $rows = DB::table('admin_sessions')->where('expires', '>', $t)->where('last_seen', '>', $t - AdminSession::IDLE_DAYS * 86400000)->orderByDesc('last_seen')->get();
        return Respond::json($rows->map(fn ($s) => ['id' => substr($s->id, 0, 16), 'current' => $s->id === $me->id, 'created' => (int) $s->created, 'lastSeen' => (int) $s->last_seen,
            'country' => $s->country] + Util::parseDevice($s->ua ?? ''))->all());
    }

    public function revokeSession(Request $req)
    {
        $me = AdminSession::get($req);
        $b = $this->body($req);
        if (!empty($b['others'])) DB::table('admin_sessions')->where('id', '!=', $me->id)->delete();
        elseif (is_string($b['id'] ?? null) && preg_match('/^[0-9a-f]{16}$/', $b['id'])) {
            if (str_starts_with($me->id, $b['id'])) return Respond::error('Para cerrar esta sesión usa «Cerrar sesión».', 400);
            DB::table('admin_sessions')->where('id', 'like', $b['id'] . '%')->delete();
        } else return Respond::error('Petición inválida', 400);
        Activity::log($req, 'admin', 'sesion', null, !empty($b['others']) ? 'Cerró las demás sesiones del panel' : 'Cerró una sesión del panel');
        return Respond::json(['ok' => true]);
    }

    // ---------- papelera ----------
    public function trash()
    {
        $rows = DB::table('trash')->select('code', 'name', 'kind', 'batch', 'client_id', 'scans', 'deleted_at')->orderByDesc('deleted_at')->orderBy('name')->get();
        return Respond::json($rows->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'kind' => $r->kind, 'batch' => $r->batch, 'clientId' => $r->client_id, 'scans' => (int) $r->scans,
            'deletedAt' => $r->deleted_at, 'purgeAt' => Util::now(Util::parseIso($r->deleted_at) / 1000 + Qr::TRASH_DAYS * 86400)])->all());
    }

    private function trashCodes(array $b): array
    {
        return ($b['all'] ?? null) === true ? DB::table('trash')->pluck('code')->all() : $this->validCodes($b['codes'] ?? null, PHP_INT_MAX);
    }

    public function restore(Request $req)
    {
        $codes = $this->trashCodes($this->body($req));
        if (!$codes) return Respond::error('No elegiste ningún código.', 400);
        $r = Qr::restoreFromTrash($codes);
        $n = count($r['restored']);
        Activity::log($req, 'admin', 'restaurar', $n === 1 ? $r['restored'][0] : null, "{$n} código(s) restaurados" . ($r['skipped'] ? ', ' . count($r['skipped']) . ' ya existían' : ''));
        return Respond::json(['ok' => true, 'restored' => $n, 'skipped' => count($r['skipped'])]);
    }

    public function purge(Request $req)
    {
        $codes = $this->trashCodes($this->body($req));
        if (!$codes) return Respond::error('No elegiste ningún código.', 400);
        $n = Qr::purgeTrash($codes);
        Activity::log($req, 'admin', 'borrado', $n === 1 ? $codes[0] : null, "{$n} código(s) borrados para siempre desde la papelera");
        return Respond::json(['ok' => true, 'deleted' => $n]);
    }

    // ---------- resumen semanal (clientes en riesgo, cobros, inventario bajo) ----------
    public function summary() { return Respond::json(Tasks::weeklySummary()); }

    // ---------- registro de actividad ----------
    public function activity(Request $req)
    {
        $q = DB::table('activity')->orderByDesc('id')->limit(101);
        $before = (int) $req->query('before', '0');
        if ($before > 0) $q->where('id', '<', $before);
        $actor = $req->query('actor');
        if (in_array($actor, ['admin', 'cliente', 'sistema', 'mcp'], true)) $q->where('actor', $actor);
        $code = $req->query('code');
        if (is_string($code) && preg_match(Util::CODE_RE, $code)) $q->where('code', $code);
        $term = mb_substr(trim((string) $req->query('q', '')), 0, 60);
        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $q->where(fn ($w) => $w->where('detail', 'like', $like)->orWhere('code', 'like', $like));
        }
        $rows = $q->get()->all();
        return Respond::json(['items' => array_slice($rows, 0, 100), 'more' => count($rows) > 100]);
    }

    // ---------- respaldos ----------
    public function backups() { return Respond::json(DB::table('backups')->orderByDesc('at')->get()->all()); }

    public function makeBackup(Request $req)
    {
        $last = DB::table('backups')->where('auto', 0)->orderByDesc('at')->value('at');
        if ($last && Util::ms() - Util::parseIso($last) < 60000) return Respond::error('Acabas de hacer un respaldo. Espera un minuto.', 429);
        $b = Backup::make(false);
        Activity::log($req, 'admin', 'respaldo', null, "Respaldo hecho a mano ({$b['rows']} registros)");
        return Respond::json($b, 201);
    }

    public function downloadBackup(string $id)
    {
        $b = DB::table('backups')->where('id', $id)->first();
        if (!$b) return Respond::error('Ese respaldo no existe.', 404);
        try { $paths = Backup::partPaths($b); } catch (\Throwable $e) { return Respond::error($e->getMessage(), 404); }
        return new StreamedResponse(function () use ($paths) {
            foreach ($paths as $p) readfile($p);
        }, 200, ['Content-Type' => 'application/gzip', 'Content-Disposition' => 'attachment; filename="respaldo-qr-' . substr($b->at, 0, 10) . '.json.gz"', 'Cache-Control' => 'no-store']);
    }

    public function deleteBackup(Request $req, string $id)
    {
        $b = DB::table('backups')->where('id', $id)->first();
        if (!$b) return Respond::error('Ese respaldo no existe.', 404);
        Backup::delete($b);
        Activity::log($req, 'admin', 'respaldo', null, 'Eliminó el respaldo del ' . substr($b->at, 0, 10));
        return Respond::json(['ok' => true]);
    }

    // ---------- reporte mensual: enlace para compartir ----------
    public function reportLink(Request $req)
    {
        $month = (string) $req->query('month', Report::currentMonth());
        if (!preg_match(Report::MONTH_RE, $month)) return Respond::error('Mes no válido.', 400);
        $base = config('qr.base_url');
        $code = $req->query('code');
        $client = $req->query('client');
        if (is_string($code) && preg_match(Util::CODE_RE, $code)) return Respond::json(['url' => Crypto::reportUrl($base, 'c', $code, $month), 'label' => Report::monthLabel($month)]);
        if (is_string($client) && preg_match('/^[a-z0-9]{6,20}$/', $client)) return Respond::json(['url' => Crypto::reportUrl($base, 'k', $client, $month), 'label' => Report::monthLabel($month)]);
        return Respond::error('Falta el código o el cliente.', 400);
    }

    // ---------- diseños de placas (10 × 15 cm) ----------
    public function designs()
    {
        return Respond::json(DB::table('designs')->orderBy('sort')->orderBy('created_at')->get()->map(fn ($r) => Qr::designApi($r))->all());
    }

    public function storeDesign(Request $req)
    {
        $file = $req->file('image');
        if (!$file || !$file->isValid() || !$file->getSize()) return Respond::error('Elige la imagen del diseño.', 400);
        if ($file->getSize() > 10 * 1048576) return Respond::error('La imagen pesa más de 10 MB.', 400);
        $bytes = file_get_contents($file->getRealPath());
        $type = Util::sniffType($bytes);
        if ($type !== 'image/jpeg' && $type !== 'image/png') return Respond::error('El diseño debe ser una imagen JPG o PNG.', 400);
        $d = Qr::designFields(array_filter($req->request->all(), 'is_string'));
        if (isset($d['error'])) return Respond::error($d['error'], 400);
        $id = Util::randomId(10);
        Files::put("d/{$id}", $bytes, ['type' => $type]);
        $max = (int) DB::table('designs')->max('sort');
        DB::table('designs')->insert(['id' => $id, ...$d, 'img_type' => $type, 'sort' => $max + 1, 'created_at' => Util::now()]);
        return Respond::json(Qr::designApi(DB::table('designs')->where('id', $id)->first()), 201);
    }

    public function designImage(Request $req, string $id)
    {
        $row = DB::table('designs')->where('id', $id)->first();
        if (!$row) return Respond::error('Ese diseño no existe.', 404);
        $meta = Files::meta("d/{$id}");
        if (!$meta) return Respond::error('No se encontró la imagen.', 404);
        return Respond::file("d/{$id}", $req->method(), ['Content-Type' => $meta->type ?: $row->img_type, 'Cache-Control' => 'private, max-age=86400']);
    }

    public function updateDesign(Request $req, string $id)
    {
        $row = DB::table('designs')->where('id', $id)->first();
        if (!$row) return Respond::error('Ese diseño no existe.', 404);
        $d = Qr::designFields(array_merge((array) $row, $this->body($req)));
        if (isset($d['error'])) return Respond::error($d['error'], 400);
        DB::table('designs')->where('id', $id)->update(['name' => $d['name'], 'box_x' => $d['box_x'], 'box_y' => $d['box_y'], 'box_s' => $d['box_s']]);
        return Respond::json(Qr::designApi(DB::table('designs')->where('id', $id)->first()));
    }

    public function destroyDesign(string $id)
    {
        $row = DB::table('designs')->where('id', $id)->first();
        if (!$row) return Respond::error('Ese diseño no existe.', 404);
        DB::table('designs')->where('id', $id)->delete();
        Files::delete("d/{$id}");
        return Respond::json(['ok' => true]);
    }
}
