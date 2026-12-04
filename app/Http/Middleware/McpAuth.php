<?php

namespace App\Http\Middleware;

use App\Support\Activity;
use App\Support\Crypto;
use App\Support\Limits;
use App\Support\Util;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Servidor MCP (/mcp): solo entra quien mande «Authorization: Bearer <MCP_SECRET>».
 * La llave es propia del MCP (no sirve la contraseña del panel) y los intentos fallidos bloquean la IP.
 * Va fuera del grupo «qr» porque los clientes MCP no mandan Origin; aquí se repite lo que hace falta de QrGuard.
 */
class McpAuth
{
    private const MAX_FAILS = 10;
    private const LOCK_MS = 15 * Limits::MIN;

    public function handle(Request $req, Closure $next): Response
    {
        $isLocal = (bool) config('qr.local') || in_array($req->getHost(), ['localhost', '127.0.0.1'], true);
        if (!$isLocal && !$req->isSecure()) return $this->error('Usa https.', 403);
        if (!self::secretOk()) return $this->error('El servidor MCP está apagado: define MCP_SECRET en el archivo .env (32 caracteres o más, distinta de ADMIN_PASSWORD y QR_SESSION_SECRET).', 503);

        $key = 'mcp:' . Util::clientIp($req);
        if (Limits::isLocked($key)) return $this->error('Demasiados intentos fallidos. Espera unos minutos.', 429);
        $token = (string) $req->bearerToken();
        if ($token === '' || !Crypto::sameSecret($token, (string) config('qr.mcp_secret'))) {
            Limits::registerFail($key, self::MAX_FAILS, self::LOCK_MS);
            return $this->error('Llave no válida.', 401);
        }
        if (!Limits::allow('MCP_LIMITER', $key)) return $this->error('Demasiadas consultas seguidas. Espera un minuto.', 429);

        $res = $next($req);
        self::logToolCalls($req);
        $res->headers->set('Cache-Control', 'no-store');
        $res->headers->set('X-Content-Type-Options', 'nosniff');
        $res->headers->set('X-Robots-Tag', 'noindex, nofollow');
        return $res;
    }

    /**
     * Cada herramienta que usa el asistente queda en el Registro de actividad (actor «mcp», acción «consulta»),
     * con su nombre y lo que se le preguntó: «inventario», «enlace_reporte_cliente · cliente: Café Aroma · mes: octubre».
     * Las demás llamadas del protocolo (initialize, tools/list…) no se anotan.
     */
    private static function logToolCalls(Request $req): void
    {
        $body = json_decode((string) $req->getContent(), true);
        if (!is_array($body)) return;
        $calls = array_is_list($body) ? $body : [$body];   // JSON-RPC admite varias llamadas en un solo envío
        foreach ($calls as $c) {
            if (!is_array($c) || ($c['method'] ?? null) !== 'tools/call') continue;
            $name = is_string($c['params']['name'] ?? null) ? mb_substr($c['params']['name'], 0, 60) : '?';
            $args = is_array($c['params']['arguments'] ?? null) ? $c['params']['arguments'] : [];
            $parts = [$name];
            foreach ($args as $k => $v) {
                if (is_scalar($v)) $parts[] = mb_substr((string) $k, 0, 30) . ': ' . mb_substr((string) $v, 0, 80);
            }
            Activity::log($req, 'mcp', 'consulta', null, implode(' · ', $parts));
        }
    }

    /** La llave existe, es larga y no se reutiliza la del panel ni la de las firmas */
    public static function secretOk(): bool
    {
        $s = (string) config('qr.mcp_secret');
        return strlen($s) >= 32 && $s !== (string) config('qr.admin_password') && $s !== (string) config('qr.session_secret');
    }

    private function error(string $msg, int $status): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => $msg]], $status, ['Cache-Control' => 'no-store']);
    }
}
