<?php

namespace App\Http\Controllers;

use App\Support\Billing;
use App\Support\Card;
use App\Support\Crypto;
use App\Support\Files;
use App\Support\Limits;
use App\Support\Menu;
use App\Support\MenuChat;
use App\Support\Qr;
use App\Support\Report;
use App\Support\Respond;
use App\Support\Util;
use App\Support\Wifi;
use App\Views\CardPage;
use App\Views\MenuPage;
use App\Views\Pages;
use App\Views\ReportPage;
use App\Views\WifiPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Rutas públicas: lectura del QR o del chip, fotos, archivos, contacto y reporte firmado. */
class PublicController extends Controller
{
    private const SANDBOX = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";

    private static function suspendedPage()
    {
        return Respond::message('Servicio suspendido', 'Este código está suspendido temporalmente. Si eres el dueño del negocio, comunícate con tu proveedor para reactivarlo.', 403);
    }

    /** /r/<código> (QR) y /n/<código> (chip NFC) */
    public function scan(Request $req, string $code)
    {
        $source = str_starts_with($req->getPathInfo(), '/n/') ? 'nfc' : 'qr';
        $qr = DB::selectOne('SELECT q.code, q.kind, q.destination, q.active, q.file_name, q.card, q.menu, q.wifi, ' . Qr::PLAN_COLS . ' FROM qrs q LEFT JOIN plans p ON p.id = q.plan_id WHERE q.code = ?', [$code]);
        if (!$qr) {
            if (!Limits::allow('SCAN_IP_LIMITER', 'miss:' . Util::clientIp($req))) return Respond::message('Demasiadas consultas', 'Espera un minuto e inténtalo de nuevo.', 429);
            return Respond::message('Código no encontrado', 'Este código no existe.', 404);
        }
        if (!$qr->active) return Respond::message('Código desactivado', 'Este código está pausado temporalmente.', 410);
        if (Billing::suspended($qr)) return self::suspendedPage();
        $c = $qr->code;
        app()->terminating(function () use ($req, $c, $source) {
            try { Qr::recordScan($req, $c, $source); } catch (\Throwable $e) { report($e); }
        });
        $noRef = ['Referrer-Policy' => 'no-referrer'];
        if ($qr->kind === 'file' && $qr->file_name) return Respond::redirect(Qr::fileUrl($qr), 302, $noRef);
        if ($qr->kind === 'url' && $qr->destination) return Respond::redirect($qr->destination, 302, $noRef);
        $base = config('qr.base_url');
        if ($qr->kind === 'card' && ($card = Card::parse($qr->card))) {
            return Respond::html(CardPage::render($card, $c, $base, Card::imgUrl($c, $card['photoKey'] ?? null), Card::imgUrl($c, $card['coverKey'] ?? null)), 200, $noRef);
        }
        if ($qr->kind === 'menu' && ($menu = Menu::parse($qr->menu))) return Respond::html(MenuPage::render($menu, $c, $base), 200, $noRef);
        if ($qr->kind === 'wifi' && ($wifi = Wifi::parse($qr->wifi))) return Respond::html(WifiPage::render($wifi), 200, $noRef);
        return Respond::html(Pages::emptyQr($c));
    }

    /** POST /chat/<código>: el chat «¿Qué me recomiendas?» del menú público */
    public function menuChat(Request $req, string $code, MenuChat $chat)
    {
        $qr = DB::selectOne('SELECT q.code, q.kind, q.active, q.menu, ' . Qr::PLAN_COLS . ' FROM qrs q LEFT JOIN plans p ON p.id = q.plan_id WHERE q.code = ?', [$code]);
        $menu = $qr && $qr->kind === 'menu' ? Menu::parse($qr->menu) : null;
        if (!$menu || !$qr->active || Billing::suspended($qr)) return Respond::error('Este menú no está disponible.', 404);
        return $chat->handle($req, $qr, $menu);
    }

    /** Fotos del menú digital (el id es aleatorio y no se puede adivinar) */
    public function menuPhoto(Request $req, string $code, string $id)
    {
        $key = "m/{$code}/{$id}";
        $meta = Files::meta($key);
        if (!$meta) return new Response('No encontrado', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        return Respond::file($key, $req->method(), ['Content-Type' => $meta->type ?: 'image/jpeg', 'Cache-Control' => 'public, max-age=604800, immutable',
            'Content-Security-Policy' => self::SANDBOX, 'Cross-Origin-Resource-Policy' => 'cross-origin']);
    }

    /** Tarjeta: archivo de contacto (.vcf) */
    public function vcard(Request $req, string $code)
    {
        $qr = DB::selectOne('SELECT q.code, q.kind, q.active, q.card, ' . Qr::PLAN_COLS . ' FROM qrs q LEFT JOIN plans p ON p.id = q.plan_id WHERE q.code = ?', [$code]);
        if (Billing::suspended($qr)) return self::suspendedPage();
        $card = $qr && $qr->kind === 'card' && $qr->active ? Card::parse($qr->card) : null;
        if (!$card) return Respond::message('Tarjeta no disponible', 'Este código ya no tiene una tarjeta de presentación.', 404);
        $photo = null;
        if (!empty($card['photoKey']) && ($meta = Files::meta($card['photoKey'])) && $meta->size < 400000) {
            $bytes = Files::get($card['photoKey']);
            if ($bytes !== null) $photo = ['type' => $meta->type ?: 'image/jpeg', 'base64' => base64_encode($bytes)];
        }
        $fname = Util::stripAccents(($card['person'] ?? '') ?: $card['name']);
        $fname = mb_substr(preg_replace('/\s+/', '_', trim(preg_replace('/[^\w\- ]+/', '', $fname))), 0, 60) ?: 'contacto';
        $body = $req->method() === 'HEAD' ? '' : Card::vcard($card, config('qr.base_url') . "/r/{$qr->code}", $photo);
        return new Response($body, 200, ['Content-Type' => 'text/vcard; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"{$fname}.vcf\"", 'Cache-Control' => 'no-cache']);
    }

    /** Foto y portada de la tarjeta */
    public function cardImage(Request $req, string $code, string $id)
    {
        $qr = DB::table('qrs')->select('kind', 'active', 'card')->where('code', $code)->first();
        $card = $qr && $qr->active ? Card::parse($qr->card) : null;
        $key = null;
        foreach ([$card['photoKey'] ?? null, $card['coverKey'] ?? null] as $k) if ($k && basename($k) === $id) $key = $k;
        $meta = $key ? Files::meta($key) : null;
        if (!$meta) return new Response('No encontrado', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        return Respond::file($key, $req->method(), ['Content-Type' => $meta->type ?: 'image/jpeg', 'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => self::SANDBOX, 'Cross-Origin-Resource-Policy' => 'cross-origin']);
    }

    /** Archivo de un QR */
    public function file(Request $req, string $code)
    {
        $qr = DB::selectOne('SELECT q.active, q.kind, q.file_key, q.file_name, q.file_type, ' . Qr::PLAN_COLS . ' FROM qrs q LEFT JOIN plans p ON p.id = q.plan_id WHERE q.code = ?', [$code]);
        if (!$qr || $qr->kind !== 'file' || !$qr->file_key) return Respond::message('Archivo no disponible', 'Este código ya no muestra un archivo.', 404);
        if (!$qr->active) return Respond::message('Código desactivado', 'Este código está pausado temporalmente.', 410);
        if (Billing::suspended($qr)) return self::suspendedPage();
        if (!Files::absolutePath($qr->file_key)) return Respond::message('Archivo no disponible', 'No se encontró el archivo.', 404);
        $ascii = preg_replace('/["\\\\]/', '_', preg_replace('/[^\x20-\x7e]/', '_', $qr->file_name));
        $headers = [
            'Content-Type' => $qr->file_type ?: 'application/octet-stream',
            'Content-Disposition' => "inline; filename=\"{$ascii}\"; filename*=UTF-8''" . Util::encodeURIComponent($qr->file_name),
            'Cache-Control' => 'no-cache', 'Referrer-Policy' => 'no-referrer',
        ];
        // Las imágenes se muestran en un documento aislado; los PDF usan el visor del navegador
        if (str_starts_with((string) $qr->file_type, 'image/')) $headers['Content-Security-Policy'] = self::SANDBOX;
        return Respond::file($qr->file_key, $req->method(), $headers);
    }

    /** Reporte mensual (enlace firmado que el administrador comparte con su cliente) */
    public function report(Request $req, string $kind, string $id, string $month, string $sig)
    {
        $asPdf = str_ends_with($sig, '.pdf');
        if ($asPdf) $sig = substr($sig, 0, -4);
        if (!config('qr.session_secret') || !preg_match(Report::MONTH_RE, $month) || strlen($sig) !== 22 || !hash_equals(Crypto::reportSig($kind, $id, $month), $sig))
            return Respond::message('Enlace no válido', 'Este enlace de reporte no es válido. Pide uno nuevo.', 404);
        if (!Limits::allow('AUTH_LIMITER', 'report:' . Util::clientIp($req))) return Respond::message('Demasiadas consultas', 'Espera un minuto e inténtalo de nuevo.', 429);
        if ($kind === 'c') {
            $q = DB::table('qrs')->select('code', 'name', 'kind', 'client_id')->where('code', $id)->first();
            if (!$q) return Respond::message('Reporte no disponible', 'Este código ya no existe.', 404);
            $cl = $q->client_id ? DB::table('clients')->where('id', $q->client_id)->value('name') : null;
            $title = $cl && $cl !== $q->name ? "{$cl} · {$q->name}" : $q->name;
            $codes = [$q];
        } else {
            $cl = DB::table('clients')->select('id', 'name')->where('id', $id)->first();
            if (!$cl) return Respond::message('Reporte no disponible', 'Este cliente ya no existe.', 404);
            $codes = DB::table('qrs')->select('code', 'name', 'kind')->where('client_id', $id)->orderBy('created_at')->get()->all();
            $title = $cl->name;
        }
        $data = Report::data($title, array_map(fn ($c) => ['code' => $c->code, 'name' => $c->name, 'kind' => $c->kind], $codes), $month);
        if ($asPdf) {
            $fname = substr(preg_replace('/_+/', '_', preg_replace('/[^A-Za-z0-9_-]+/', '_', Util::stripAccents("Reporte_{$month}_{$title}"))), 0, 80) . '.pdf';
            return new Response(ReportPage::pdf($data), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$fname}\"",
                'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff']);
        }
        return Respond::html(ReportPage::html($data, "{$sig}.pdf"), 200, ['Referrer-Policy' => 'no-referrer']);
    }

    public function robots() { return new Response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=300']); }

    public function securityTxt()
    {
        return new Response("Contact: https://skyzotecnology.online/\nExpires: 2027-12-31T00:00:00.000Z\nPreferred-Languages: es, en\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=300']);
    }

    public function notFound(Request $req)
    {
        return str_starts_with($req->getPathInfo(), '/api/') ? Respond::error('No encontrado', 404) : Respond::message('Página no encontrada', 'Esta dirección no existe.', 404);
    }
}
