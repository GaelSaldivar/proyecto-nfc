<?php

namespace App\Support;

use App\Views\Pages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Cookie;

/** Respuestas con encabezados de seguridad. */
class Respond
{
    public static function json($data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function error(string $msg, int $status): JsonResponse
    {
        return self::json(['error' => $msg], $status);
    }

    /**
     * HTML con CSP estricta: los <script> llevan un nonce nuevo en cada respuesta (nada de 'unsafe-inline').
     * Todo lo que viene del usuario pasa por esc(), así que no puede aparecer un «<script» que no sea nuestro.
     */
    public static function html(string $body, int $status = 200, array $extra = [], array $cookies = []): Response
    {
        $nonce = Util::b64url(random_bytes(16));
        $csp = implode('; ', [
            "default-src 'none'", "script-src 'self' 'nonce-{$nonce}'", "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:", "font-src 'self'", "connect-src 'self'", "form-action 'self'",
            "frame-ancestors 'none'", "base-uri 'none'", "object-src 'none'", "manifest-src 'self'",
            ...(config('qr.local') ? [] : ['upgrade-insecure-requests']),
        ]);
        $res = new Response(str_replace('<script', '<script nonce="' . $nonce . '"', $body), $status, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => $csp, 'X-Frame-Options' => 'DENY', ...$extra,
        ]);
        foreach ($cookies as $c) $res->headers->setCookie($c);
        return $res;
    }

    public static function message(string $title, string $text, int $status, string $extra = ''): Response
    {
        return self::html(Pages::message($title, $text, $extra), $status);
    }

    /** @param Cookie[] $cookies */
    public static function redirect(string $location, int $status = 303, array $extra = [], array $cookies = []): Response
    {
        $res = new Response('', $status, ['Location' => $location, 'Cache-Control' => 'no-store, max-age=0', ...$extra]);
        foreach ($cookies as $c) $res->headers->setCookie($c);
        return $res;
    }

    /** Imagen o archivo guardado, en un documento aislado */
    public static function file(string $key, string $method, array $headers): \Symfony\Component\HttpFoundation\Response
    {
        $path = Files::absolutePath($key);
        if (!$path) return new Response('No encontrado', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        if ($method === 'HEAD') return new Response('', 200, $headers + ['Content-Length' => (string) filesize($path)]);
        return new \Symfony\Component\HttpFoundation\BinaryFileResponse($path, 200, $headers, false, null, false, false);
    }
}
