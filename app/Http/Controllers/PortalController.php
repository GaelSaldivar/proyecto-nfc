<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\Billing;
use App\Support\Card;
use App\Support\Cookies;
use App\Support\Crypto;
use App\Support\Limits;
use App\Support\Menu;
use App\Support\MenuDescribe;
use App\Support\MenuFromPhoto;
use App\Support\Qr;
use App\Support\Report;
use App\Support\Respond;
use App\Support\Util;
use App\Views\Html;
use App\Views\Pages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Acceso único del cliente (/cliente) y edición de sus códigos (/editar/<código>). */
class PortalController extends Controller
{
    public const COOKIE = '__Host-qr_client';
    private const DAYS = 7;
    private const NEXT_RE = '#^/editar/[A-Za-z0-9_-]{1,40}$#';   // a dónde puede volver después de entrar

    // cambiar la contraseña cierra sus sesiones
    private static function purpose(object $c): string { return "portal:{$c->id}:{$c->portal_pw}"; }

    private static function cookieFor(object $c)
    {
        return Cookies::make(self::COOKIE, Crypto::makeToken(self::purpose($c), (Util::ms() + self::DAYS * 86400000) . ".{$c->id}"), self::DAYS * 86400);
    }

    public static function readPortal(Request $req): ?object
    {
        $tok = $req->cookies->get(self::COOKIE);
        if (!$tok || strlen($tok) > 300) return null;
        $id = explode('.', $tok)[1] ?? '';
        if (!preg_match('/^[a-z0-9]{6,20}$/', $id)) return null;
        $c = DB::table('clients')->where('id', $id)->first();
        if (!$c || !$c->portal_enabled || !$c->portal_pw) return null;
        return Crypto::readToken(self::purpose($c), $tok) ? $c : null;
    }

    private function data(object $c, array $extra = []): array
    {
        $qrs = DB::table('qrs')->select('code', 'name', 'kind', 'menu', 'perms', 'scans')->where('client_id', $c->id)->orderBy('created_at')->orderBy('seq')->get();
        $week = [];
        if ($c->portal_stats) {
            foreach (Util::chunks($qrs->pluck('code')->all()) as $chunk) {
                foreach (DB::table('scans')->selectRaw('code, COUNT(*) AS n')->whereIn('code', $chunk)->where('at', '>=', Util::isoAgo(7))->groupBy('code')->get() as $r) $week[$r->code] = (int) $r->n;
            }
        }
        $plans = DB::select('SELECT * FROM plans WHERE client_id = ? OR id IN (SELECT plan_id FROM qrs WHERE client_id = ? AND plan_id IS NOT NULL) ORDER BY next_due', [$c->id, $c->id]);
        $pays = DB::table('payments')->where('client_id', $c->id)->orderByDesc('paid_at')->orderByDesc('folio')->limit(24)->get();
        $reports = [];
        if ($c->portal_stats && $qrs->count()) {
            $cur = Report::currentMonth();
            $prev = Report::prevMonth($cur);
            $reports = [['label' => Report::monthLabel($prev), 'url' => Crypto::reportUrl('', 'k', $c->id, $prev)], ['label' => Report::monthLabel($cur) . ' (en curso)', 'url' => Crypto::reportUrl('', 'k', $c->id, $cur)]];
        }
        return ['client' => $c, 'reports' => $reports, 'flash' => '', 'error' => '', ...$extra,
            'codes' => $qrs->map(fn ($q) => ['code' => $q->code, 'name' => $q->name, 'kind' => $q->kind,
                'label' => $q->kind === 'menu' && (Menu::parse($q->menu)['mode'] ?? null) === 'catalogo' ? 'Catálogo' : '',
                'week' => $c->portal_stats ? ($week[$q->code] ?? 0) : null, 'total' => (int) $q->scans, 'editable' => Qr::perms($q)['access']])->all(),
            'plans' => array_map(function ($p) {
                $st = Billing::status($p);
                return ['name' => $p->name, 'statusKey' => $st['key'], 'statusLabel' => Billing::STATUS[$st['key']], 'due' => $p->active ? Billing::fmtDay($p->next_due) : '',
                    'amount' => Billing::money($p->amount), 'period' => Billing::PERIODS[$p->period] ?? $p->period];
            }, $plans),
            'payments' => $pays->map(fn ($x) => ['date' => Billing::fmtDay($x->paid_at), 'concept' => $x->plan_name ?: 'Pago', 'amount' => Billing::money($x->amount)])->all(),
        ];
    }

    /** GET /cliente: inicio de sesión o sus códigos */
    public function home(Request $req)
    {
        $c = self::readPortal($req);
        if (!$c) {
            $next = (string) $req->query('next', '');
            return Respond::html(Pages::portalLogin('', '', preg_match(self::NEXT_RE, $next) ? $next : ''));
        }
        return Respond::html(Pages::portalHome($this->data($c, ['flash' => $req->query('ok') ? 'Contraseña cambiada.' : ''])));
    }

    /** POST /cliente: entrar */
    public function login(Request $req)
    {
        $ip = Util::clientIp($req);
        $user = mb_substr(mb_strtolower(trim((string) $req->input('user', ''))), 0, 40);
        $pw = mb_substr(trim((string) $req->input('password', '')), 0, 100);
        $nextIn = (string) $req->input('next', '');
        $next = preg_match(self::NEXT_RE, $nextIn) ? $nextIn : '';
        $fail = fn ($msg, $st) => Respond::html(Pages::portalLogin($msg, $user, $next), $st);
        if (!Limits::allow('AUTH_LIMITER', "portal:{$ip}") || Limits::isLocked("portal:{$ip}")) return $fail('Demasiados intentos. Espera unos minutos.', 429);
        if ($user !== '' && Limits::isLocked("portaluser:{$user}")) return $fail('Este usuario está bloqueado por demasiados intentos. Inténtalo en una hora.', 429);
        $c = $user !== '' ? DB::table('clients')->where('portal_user', $user)->first() : null;
        if (!$c || !$c->portal_enabled || !$c->portal_pw) Crypto::hashClientPw($pw ?: 'x');   // mismo tiempo de respuesta: no revela qué usuarios existen
        if (!$c || !$c->portal_enabled || !$c->portal_pw || !Crypto::checkClientPw($pw, $c->portal_pw)) {
            Limits::registerFail("portal:{$ip}", 8, 15 * Limits::MIN);
            if ($c && Limits::registerFail("portaluser:{$user}", 20, 60 * Limits::MIN)) Activity::log($req, 'sistema', 'bloqueo', null, "Acceso de {$c->name}: bloqueado 1 hora por contraseñas equivocadas");
            return $fail('Usuario o contraseña incorrectos.', 401);
        }
        Limits::clearFails("portal:{$ip}");
        if (!Crypto::isHashedPw($c->portal_pw) && !Crypto::isSealedPw($c->portal_pw)) {
            $sealed = Crypto::sealPw($c->portal_pw);
            DB::table('clients')->where('id', $c->id)->update(['portal_pw' => $sealed]);
            $c->portal_pw = $sealed;
        }
        Activity::log($req, 'cliente', 'entrar', null, "{$c->name} entró a su acceso de cliente");
        return Respond::redirect($next ?: '/cliente', 303, [], [self::cookieFor($c)]);
    }

    public function logout()
    {
        return Respond::redirect('/cliente', 303, [], [Cookies::clear(self::COOKIE)]);
    }

    /** POST /cliente/contrasena */
    public function password(Request $req)
    {
        $c = self::readPortal($req);
        if (!$c) return Respond::redirect('/cliente');
        if ((int) $c->portal_pw_change === 0) return Respond::html(Pages::portalHome($this->data($c, ['error' => 'Tu contraseña la administra Skyzo. Si necesitas cambiarla, pídesela.'])), 403);
        if (!Limits::allow('WRITE_LIMITER', "portal:{$c->id}")) return Respond::message('Demasiados cambios', 'Espera un minuto y vuelve a intentarlo.', 429);
        $pw = trim((string) $req->input('password', ''));
        $bad = Crypto::validClientPassword($pw, (string) $c->portal_user);
        if ($bad) return Respond::html(Pages::portalHome($this->data($c, ['error' => $bad])), 400);
        $hashed = Crypto::hashClientPw($pw);
        DB::table('clients')->where('id', $c->id)->update(['portal_pw' => $hashed, 'updated_at' => Util::now()]);
        Activity::log($req, 'cliente', 'contrasena', null, "{$c->name} cambió la contraseña de su acceso");
        $c->portal_pw = $hashed;
        return Respond::redirect('/cliente?ok=1', 303, [], [self::cookieFor($c)]);
    }

    /** Cualquier otra ruta de /cliente/… */
    public function other() { return Respond::redirect('/cliente'); }

    // ==================== /editar/<código>[/acción] ====================
    public function edit(Request $req, string $code, string $action = '')
    {
        $action = $action === '' ? '' : '/' . $action;
        $json = in_array($action, ['/menu', '/menu/photo', '/menu/from-photo', '/menu/describe', '/menu/disponible'], true);
        $editPath = "/editar/{$code}";
        $method = $req->method();
        if ($action === '/salir') return Respond::redirect('/cliente');
        $pc = self::readPortal($req);
        if (!$pc) return $json ? Respond::error('Tu sesión terminó. Vuelve a entrar a tu cuenta.', 401) : Respond::redirect('/cliente?next=' . Util::encodeURIComponent($editPath));
        $qr = Qr::row($code);
        $toCodes = '<a href="/cliente" class="btn btn-primary w-full py-2.5!">Ir a mis códigos</a>';
        if (!$qr || !$qr->client_id || $qr->client_id !== $pc->id) {   // sin cliente vinculado nadie lo edita; y nunca un código ajeno
            $msg = $qr && !$qr->client_id ? 'Este código todavía no está vinculado a ninguna cuenta. Pídele a Skyzo que lo active.' : 'Este código no pertenece a tu cuenta.';
            return $json ? Respond::error($msg, 403) : Respond::message('No puedes editar este código', $msg, 403, $toCodes);
        }
        $perms = Qr::perms($qr);
        if (!$perms['access']) {
            $msg = 'Este código lo administra directamente Skyzo y no se puede editar desde aquí.';
            return $json ? Respond::error($msg, 403) : Respond::message('Edición no disponible', $msg, 403, $toCodes);
        }
        // Lo que el administrador no permite no se puede hacer (aunque alguien arme la petición a mano)
        $tabs = Qr::clientTabs($qr, $perms);
        if (isset(Qr::ACTION_TAB[$action]) && !in_array(Qr::ACTION_TAB[$action], $tabs, true)) {
            $msg = 'No tienes permiso para hacer este cambio. Pídeselo al administrador.';
            return $json ? Respond::error($msg, 403) : Respond::message('Sin permiso', $msg, 403);
        }
        if (!in_array($method, ['GET', 'HEAD'], true) && !in_array($action, ['/menu/photo', '/menu/from-photo', '/menu/describe'], true) && !Limits::allow('WRITE_LIMITER', "w:{$code}"))
            return $json ? Respond::error('Demasiados cambios seguidos. Espera un minuto.', 429) : Respond::message('Demasiados cambios', 'Espera un minuto y vuelve a intentarlo.', 429);
        $opts = function (array $extra = []) use ($qr, $perms, $tabs, $pc) {
            $stats = null;
            if ($perms['stats'] || $pc->portal_stats) {
                $stats = Qr::clientStats($qr);
                $cur = Report::currentMonth();
                $prev = Report::prevMonth($cur);
                $stats['reports'] = [['label' => Report::monthLabel($prev), 'url' => Crypto::reportUrl('', 'c', $qr->code, $prev)], ['label' => Report::monthLabel($cur) . ' (en curso)', 'url' => Crypto::reportUrl('', 'c', $qr->code, $cur)]];
            }
            $plan = $qr->plan_id ? DB::table('plans')->where('id', $qr->plan_id)->first() : null;
            $billing = $plan ? ['key' => Billing::status($plan)['key'], 'due' => Billing::fmtDay($plan->next_due)] : null;
            return ['maxMb' => Qr::MAX_FILE_MB, 'editorV' => Html::version('menu-editor.js'), 'perms' => $perms, 'tabs' => $tabs, 'stats' => $stats, 'billing' => $billing, 'client' => $pc, ...$extra];
        };
        $isJson = fn () => strtolower(trim(explode(';', (string) $req->headers->get('Content-Type'))[0])) === 'application/json';

        if ($action === '/menu' && $method === 'PUT') {
            if (!$isJson()) return Respond::error('Tipo de contenido no admitido', 415);
            $body = json_decode($req->getContent(), true);
            if (!is_array($body)) return Respond::error('Petición inválida', 400);
            $err = Qr::saveMenu($qr, $body, 'cliente');
            if ($err) return Respond::error($err, 400);
            Activity::log($req, 'cliente', 'contenido', $code, 'Menú: ' . mb_substr((string) ($body['name'] ?? ''), 0, 80));
            return Respond::json(['ok' => true]);
        }
        if ($action === '/menu/disponible' && $method === 'PATCH') {
            if (!$isJson()) return Respond::error('Tipo de contenido no admitido', 415);
            $r = Qr::setItemAvailable($qr, json_decode($req->getContent(), true));
            if (isset($r['error'])) return Respond::error($r['error'], !empty($r['missing']) ? 409 : 400);
            Activity::log($req, 'cliente', 'agotado', $code, $r['detail']);
            return Respond::json(['ok' => true]);
        }
        if ($action === '/menu/photo' && $method === 'POST') {
            $r = Qr::saveMenuPhoto($qr, $req->file('photo'), true);
            return Respond::json($r, isset($r['error']) ? 400 : 200);
        }
        if ($action === '/menu/from-photo' && $method === 'POST') {   // tiene su propio límite (cada lectura llama a la IA)
            return app(MenuFromPhoto::class)->handle($req, $qr, 'cliente');
        }
        if ($action === '/menu/describe' && $method === 'POST') {   // también tiene su propio límite
            if (!$isJson()) return Respond::error('Tipo de contenido no admitido', 415);
            return app(MenuDescribe::class)->handle($req, $qr, 'cliente');
        }
        if ($json) return Respond::error('Método no permitido', 405);
        if ($method === 'GET' || $method === 'HEAD') {
            if ($action) return Respond::redirect($editPath);
            $ok = (string) $req->query('ok', '');
            return Respond::html(Pages::edit($qr, $opts(['flash' => in_array($ok, ['enlace', 'archivo', 'tarjeta', 'wifi'], true) ? $ok : '', 'tab' => (string) $req->query('tab', '')])));
        }
        if ($method !== 'POST') return Respond::redirect($editPath);
        $strings = fn () => array_filter($req->request->all(), 'is_string');

        if ($action === '/enlace') {
            $u = $req->input('url');
            $err = Qr::saveUrl($qr, $u, 'cliente');
            if ($err) return Respond::html(Pages::edit($qr, $opts(['error' => $err, 'tab' => 'enlace'])), 400);
            Activity::log($req, 'cliente', 'contenido', $code, 'Enlace: ' . Util::normalizeUrl($u));
            return Respond::redirect("{$editPath}?ok=enlace");
        }
        if ($action === '/wifi') {
            $raw = $strings();
            $err = Qr::saveWifi($qr, $raw, 'cliente');
            if ($err) { $bad = clone $qr; $bad->wifi = Util::json($raw); return Respond::html(Pages::edit($bad, $opts(['error' => $err, 'tab' => 'wifi'])), 400); }
            Activity::log($req, 'cliente', 'contenido', $code, 'Wi-Fi: ' . mb_substr((string) ($raw['ssid'] ?? ''), 0, 40));
            return Respond::redirect("{$editPath}?ok=wifi");
        }
        if ($action === '/tarjeta') {
            $raw = $strings();
            $err = Qr::saveCard($qr, $raw, 'cliente');
            if (!$err) {
                // foto y portada: se quitan o se reemplazan (cada una con su casilla «quitar»)
                foreach ([['photo', 'removePhoto', 'photoKey'], ['cover', 'removeCover', 'coverKey']] as [$input, $remove, $field]) {
                    if ($err) break;
                    $cur = Qr::row($code);
                    $f = $req->file($input);
                    if ($req->input($remove) === '1') Qr::removeCardImage($cur, $field);
                    elseif ($f && $f->getSize()) $err = Qr::saveCardImage($cur, $f, $field);
                }
            }
            if ($err) {
                $bad = clone $qr;
                $bad->card = Util::json(array_merge(Card::parse($qr->card) ?: [], $raw));
                return Respond::html(Pages::edit($bad, $opts(['error' => $err, 'tab' => 'tarjeta'])), 400);
            }
            Activity::log($req, 'cliente', 'contenido', $code, 'Tarjeta: ' . mb_substr((string) ($raw['name'] ?? ''), 0, 80));
            return Respond::redirect("{$editPath}?ok=tarjeta");
        }
        if ($action === '/archivo') {
            $f = $req->file('file');
            $err = Qr::saveFile($qr, $f, 'cliente');
            if ($err) return Respond::html(Pages::edit($qr, $opts(['error' => $err, 'tab' => 'archivo'])), 400);
            Activity::log($req, 'cliente', 'contenido', $code, 'Archivo: ' . Util::cleanName($f?->getClientOriginalName()));
            return Respond::redirect("{$editPath}?ok=archivo");
        }
        return Respond::redirect($editPath);
    }
}
