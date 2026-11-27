<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Utilidades comunes.
 * Las fechas se guardan como texto ISO 8601 en UTC («2026-11-26T10:00:00.000Z»), igual que antes,
 * para que el panel y los respaldos sigan funcionando sin cambios.
 */
class Util
{
    public const CODE_RE = '/^[A-Za-z0-9_-]{2,40}$/';
    public const COLOR_RE = '/^#[0-9a-fA-F]{6}$/';
    public const LOGO_RE = '/^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+\/=]+$/';
    public const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789'; // sin letras que se confunden (l, 1, o, 0, i)
    public const ID_ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';
    // Vistas previas de enlaces y robots: no cuentan como lectura
    public const BOT_RE = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|discord|preview|skype|linkedin|embedly|pinterest|vkshare|curl|wget|python|httpclient|okhttp|headless|lighthouse/i';

    /** Fecha actual en UTC con milisegundos, como Date.toISOString() */
    public static function now(?float $ts = null): string
    {
        $ts ??= microtime(true);
        $ms = (int) floor(($ts - floor($ts)) * 1000);
        return gmdate('Y-m-d\TH:i:s', (int) floor($ts)) . sprintf('.%03dZ', $ms);
    }

    /** Milisegundos desde 1970 (como Date.now()) */
    public static function ms(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** ISO de hace $days días */
    public static function isoAgo(float $days): string
    {
        return self::now(microtime(true) - $days * 86400);
    }

    /** Date.parse() de un ISO → milisegundos */
    public static function parseIso(?string $iso): ?int
    {
        if (!$iso) return null;
        try {
            $d = new \DateTimeImmutable($iso);
            return (int) $d->format('Uv');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $s): string
    {
        $s = strtr($s, '-_', '+/');
        return base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4)) ?: '';
    }

    /** Cadena aleatoria sin sesgo (muestreo por rechazo) */
    public static function randomString(int $len, string $alphabet = self::ALPHABET): string
    {
        $n = strlen($alphabet);
        $limit = 256 - (256 % $n);
        $out = '';
        while (strlen($out) < $len) {
            foreach (str_split(random_bytes($len * 2)) as $ch) {
                $b = ord($ch);
                if ($b < $limit && strlen($out) < $len) $out .= $alphabet[$b % $n];
            }
        }
        return $out;
    }

    public static function randomCode(): string { return self::randomString(6); }
    public static function randomEditPw(): string { return self::randomString(10); }
    public static function randomId(int $len = 10): string { return self::randomString($len, self::ID_ALPHABET); }

    public static function esc($s): string
    {
        return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** encodeURIComponent() */
    public static function encodeURIComponent(string $s): string
    {
        return strtr(rawurlencode($s), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /** Valida y normaliza un enlace (http, https, mailto, tel, sms). Devuelve null si no sirve. */
    public static function normalizeUrl($u): ?string
    {
        $u = trim((string) ($u ?? ''));
        if ($u === '' || strlen($u) > 2048) return null;
        if (!preg_match('/^[a-z][a-z0-9+.-]*:/i', $u)) $u = 'https://' . $u;
        if (preg_match('/[\x00-\x20\x7f]/', $u) && !preg_match('/^(mailto|tel|sms):/i', $u)) {
            // espacios dentro de una URL web: se codifican como haría el navegador
            $u = preg_replace_callback('/[\x00-\x20\x7f]/', fn ($m) => rawurlencode($m[0]), $u);
        }
        $p = parse_url($u);
        if ($p === false || empty($p['scheme'])) return null;
        $scheme = strtolower($p['scheme']);
        if (!in_array($scheme, ['http', 'https', 'mailto', 'tel', 'sms'], true)) return null;
        if ($scheme === 'http' || $scheme === 'https') {
            $host = $p['host'] ?? '';
            if ($host === '' || !str_contains($host, '.') || isset($p['user']) || isset($p['pass'])) return null;
            $host = strtolower($host);
            if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
                $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
            }
            $out = $scheme . '://' . $host;
            if (isset($p['port']) && !(($scheme === 'http' && $p['port'] == 80) || ($scheme === 'https' && $p['port'] == 443))) $out .= ':' . $p['port'];
            $path = $p['path'] ?? '/';
            if ($path === '') $path = '/';
            $out .= self::encodeLoose($path);
            if (isset($p['query'])) $out .= '?' . self::encodeLoose($p['query']);
            if (isset($p['fragment'])) $out .= '#' . self::encodeLoose($p['fragment']);
            return $out;
        }
        return $scheme . ':' . substr($u, strlen($p['scheme']) + 1);
    }

    /** Codifica lo que no es ASCII imprimible (como hace new URL()) sin tocar lo ya codificado */
    private static function encodeLoose(string $s): string
    {
        return preg_replace_callback('/[^\x21-\x7e]|["<>`]/', fn ($m) => rawurlencode($m[0]), $s);
    }

    public static function parseDevice(string $ua): array
    {
        $device = preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua) ? 'tablet' : (preg_match('/Mobi|iPhone|iPod|Android/i', $ua) ? 'movil' : 'escritorio');
        $os = preg_match('/iPhone|iPad|iPod/i', $ua) ? 'iOS' : (preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/Windows/i', $ua) ? 'Windows'
            : (preg_match('/Mac OS X|Macintosh/i', $ua) ? 'macOS' : (preg_match('/CrOS/i', $ua) ? 'ChromeOS' : (preg_match('/Linux/i', $ua) ? 'Linux' : 'Otro')))));
        $browser = str_contains($ua, 'Edg/') ? 'Edge' : (str_contains($ua, 'OPR/') ? 'Opera' : (str_contains($ua, 'SamsungBrowser') ? 'Samsung Internet'
            : (str_contains($ua, 'Firefox/') ? 'Firefox' : (preg_match('/CriOS|Chrome\//', $ua) ? 'Chrome' : (str_contains($ua, 'Safari/') ? 'Safari' : 'Navegador')))));
        return ['device' => $device, 'os' => $os, 'browser' => $browser];
    }

    /** IP del visitante (si hay un proxy de confianza delante, Laravel ya la corrige con TRUSTED_PROXIES) */
    public static function clientIp(?Request $req): string
    {
        if (!$req) return 'local';
        return $req->ip() ?: 'local';
    }

    /** País del visitante: el servidor no lo conoce por sí solo, así que no se guarda */
    public static function country(?Request $req): ?string
    {
        return null;
    }

    /** Ciudad del visitante: no se guarda (igual que el país) */
    public static function city(?Request $req): ?string
    {
        return null;
    }

    /** Tipo real del archivo según sus primeros bytes */
    public static function sniffType(string $bytes): ?string
    {
        $s = substr($bytes, 0, 12);
        if (str_starts_with($s, '%PDF-')) return 'application/pdf';
        if (strlen($s) >= 4 && ord($s[0]) === 0x89 && substr($s, 1, 3) === 'PNG') return 'image/png';
        if (strlen($s) >= 3 && ord($s[0]) === 0xff && ord($s[1]) === 0xd8 && ord($s[2]) === 0xff) return 'image/jpeg';
        if (str_starts_with($s, 'RIFF') && substr($s, 8, 4) === 'WEBP') return 'image/webp';
        return null;
    }

    public static function cleanName($n): string
    {
        $n = (string) ($n ?: 'archivo');
        $n = preg_replace('/[\\\\\/\r\n"<>\x{0000}-\x{001f}\x{007f}]/u', '_', $n) ?? 'archivo';
        $n = mb_substr(trim($n), 0, 120);
        return $n !== '' ? $n : 'archivo';
    }

    /** Quita acentos (normalize('NFD') + quitar marcas) */
    public static function stripAccents(string $s): string
    {
        if (class_exists(\Normalizer::class)) $s = \Normalizer::normalize($s, \Normalizer::FORM_D) ?: $s;
        return preg_replace('/[\x{0300}-\x{036f}]/u', '', $s) ?? $s;
    }

    public static function slugify(string $s): string
    {
        $s = strtolower(self::stripAccents($s));
        $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        $s = substr($s, 0, 24);
        return $s !== '' ? $s : 'cliente';
    }

    /** Número con separador de miles como toLocaleString('es-MX') */
    public static function nf($n): string
    {
        $n = (float) ($n ?? 0);
        $dec = floor($n) == $n ? 0 : min(3, strlen(rtrim(substr(strrchr(rtrim(sprintf('%.3f', $n), '0'), '.') ?: '', 1), '0')));
        return number_format($n, $dec, '.', ',');
    }

    /** Número: 120.0 → 120 (como JSON de JavaScript) */
    public static function num($n)
    {
        if ($n === null) return null;
        $r = round((float) $n, 2);
        return floor($r) == $r && abs($r) < PHP_INT_MAX ? (int) $r : $r;
    }

    /** JSON para incrustar en <script type="application/json"> */
    public static function jsonForScript($data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?: '{}';
    }

    public static function json($data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'null';
    }

    /** Divide una lista en trozos (para consultas IN (...)) */
    public static function chunks(array $arr, int $n = 500): array
    {
        return $arr ? array_chunk(array_values($arr), $n) : [];
    }

    /** Hora de Torreón (UTC−6 todo el año): fecha YYYY-MM-DD */
    public static function todayMx(): string
    {
        return gmdate('Y-m-d', time() - 6 * 3600);
    }
}
