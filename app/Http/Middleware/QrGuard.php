<?php

namespace App\Http\Middleware;

use App\Support\Limits;
use App\Support\MenuFromPhoto;
use App\Support\Qr;
use App\Support\Respond;
use App\Support\Util;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protección común de todas las peticiones:
 *  · https obligatorio (salvo en local) y sin punto final en el dominio
 *  · CSRF: toda petición que cambia algo debe traer Origin de este mismo sitio (y Sec-Fetch-Site: same-origin)
 *  · tamaño máximo del cuerpo y límite de subidas
 *  · encabezados de seguridad en todas las respuestas
 */
class QrGuard
{
    private const MAX_BODY = 300000;          // peticiones normales (JSON / formularios)
    private const MAX_MENU_BODY = 800000;     // un menú grande (500 platillos) en JSON

    private const BASE_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), bluetooth=(), hid=(), midi=(), accelerometer=(), gyroscope=(), magnetometer=(), display-capture=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function handle(Request $req, Closure $next): Response
    {
        $isLocal = (bool) config('qr.local') || in_array($req->getHost(), ['localhost', '127.0.0.1'], true);
        config(['qr.local' => $isLocal]);
        if (!$isLocal && !$req->isSecure()) return Respond::redirect('https://' . $req->getHttpHost() . $req->getRequestUri(), 301);
        if (!$isLocal && str_ends_with($req->getHost(), '.')) return Respond::redirect($req->getScheme() . '://' . rtrim($req->getHost(), '.') . $req->getRequestUri(), 301);

        $res = $this->guard($req, $isLocal) ?? $next($req);

        foreach (self::BASE_HEADERS as $k => $v) if (!$res->headers->has($k)) $res->headers->set($k, $v);
        if (!$isLocal) $res->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');
        $res->headers->remove('X-Powered-By');
        return $res;
    }

    private function guard(Request $req, bool $isLocal): ?Response
    {
        $p = '/' . ltrim($req->getPathInfo(), '/');
        $m = $req->method();
        if ($m === 'GET' || $m === 'HEAD') return null;
        $isPublicRead = preg_match('#^/(r|n|m|v|p|f|reporte)/#', $p);
        if ($isPublicRead) return null;

        $api = str_starts_with($p, '/api/') || str_starts_with($p, '/chat/');   // responden JSON
        // CSRF: tiene que venir de esta misma página
        $origin = $req->headers->get('Origin');
        $site = $req->headers->get('Sec-Fetch-Site');
        $own = $req->getSchemeAndHttpHost();
        $okOrigin = $origin === $own || ($isLocal && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?$#', (string) $origin));
        if (!$okOrigin || ($site && $site !== 'same-origin')) {
            return $api ? Respond::error('Origen no permitido', 403)
                : Respond::message('Petición rechazada', 'El formulario no viene de esta página. Recárgala e inténtalo de nuevo.', 403);
        }
        // Tamaño máximo del cuerpo (los archivos tienen su propio límite)
        $isUpload = preg_match('#^/api/qrs/[A-Za-z0-9_-]+/(file|card/(photo|cover))$#', $p) || $p === '/api/designs' || preg_match('#^/editar/[A-Za-z0-9_-]+/(archivo|tarjeta)$#', $p);
        $isMenuPhoto = preg_match('#^/(api/qrs|editar)/[A-Za-z0-9_-]+/menu/photo$#', $p);
        $isMenu = preg_match('#^/(api/qrs|editar)/[A-Za-z0-9_-]+/menu$#', $p);
        $isMenuFromPhoto = preg_match('#^/(api/qrs|editar)/[A-Za-z0-9_-]+/menu/from-photo$#', $p);   // «Cargar desde foto»: varias fotos
        $wantsJson = $api || $isMenu || $isMenuPhoto || $isMenuFromPhoto;
        $len = (int) $req->headers->get('Content-Length', '0');
        $max = match (true) {
            (bool) $isUpload => (Qr::MAX_FILE_MB + 1) * 1048576,
            (bool) $isMenuFromPhoto => (MenuFromPhoto::MAX_PHOTOS * MenuFromPhoto::MAX_MB + 1) * 1048576,
            (bool) $isMenuPhoto => 3.2 * 1048576,
            (bool) $isMenu => self::MAX_MENU_BODY,
            default => self::MAX_BODY,
        };
        if ($len > $max) {
            return $wantsJson ? Respond::error('La petición es demasiado grande.', 413) : Respond::message('Archivo demasiado grande', 'El máximo es ' . Qr::MAX_FILE_MB . ' MB.', 413);
        }
        $ip = Util::clientIp($req);
        if ($isUpload && !Limits::allow('UPLOAD_LIMITER', $ip)) {
            return $api ? Respond::error('Demasiadas subidas seguidas. Espera un minuto.', 429) : Respond::message('Demasiadas subidas', 'Espera un minuto y vuelve a intentarlo.', 429);
        }
        if ($isMenuPhoto && !Limits::allow('MENU_PHOTO_LIMITER', $ip)) return Respond::error('Demasiadas fotos seguidas. Espera un minuto.', 429);
        return null;
    }
}
