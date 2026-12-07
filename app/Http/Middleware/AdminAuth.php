<?php

namespace App\Http\Middleware;

use App\Support\AdminSession;
use App\Support\Respond;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Panel de administración: requiere sesión. La API solo acepta JSON (salvo las subidas de archivos). */
class AdminAuth
{
    public function handle(Request $req, Closure $next): Response
    {
        $p = '/' . ltrim($req->getPathInfo(), '/');
        if (!config('qr.admin_password') || !config('qr.session_secret')) {
            return Respond::message('Falta configuración', 'Define ADMIN_PASSWORD y QR_SESSION_SECRET en el archivo .env.', 500);
        }
        if (!AdminSession::get($req)) {
            return str_starts_with($p, '/api/') ? Respond::error('Sesión caducada. Recarga la página.', 401) : Respond::redirect('/login');
        }
        if (in_array($req->method(), ['POST', 'PATCH', 'PUT'], true) && str_starts_with($p, '/api/') && !preg_match('#/(file|photo|cover|from-photo)$#', $p) && $p !== '/api/designs') {
            $ct = strtolower(trim(explode(';', (string) $req->headers->get('Content-Type'))[0]));
            if ($ct !== 'application/json') return Respond::error('Tipo de contenido no admitido', 415);
        }
        try {
            return $next($req);
        } catch (\Throwable $e) {
            report($e);
            return str_starts_with($p, '/api/') ? Respond::error('Petición inválida', 400) : Respond::message('Algo salió mal', 'Inténtalo de nuevo en un momento.', 500);
        }
    }
}
