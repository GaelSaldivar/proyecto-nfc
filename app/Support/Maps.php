<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Generador de enlaces de reseña de Google Maps.
 * A partir del enlace de un negocio obtiene su Place ID y arma https://search.google.com/local/writereview?placeid=<PLACE_ID>.
 * Los enlaces de Maps llevan el lugar como «0x<A>:0x<B>»; el Place ID «ChIJ…» es ese mismo par codificado:
 * base64url( 0A 12 09 <A en 8 bytes little-endian> 11 <B en 8 bytes little-endian> ). B es el CID del lugar.
 */
class Maps
{
    // Solo se siguen enlaces de Google (evita usar el servidor para visitar sitios arbitrarios)
    private const GOOGLE_HOST = '/^(?:[a-z0-9-]+\.)*(?:google\.[a-z]{2,3}(?:\.[a-z]{2})?|goo\.gl|g\.co|g\.page)$/i';
    private const MAX_HOPS = 6;
    private const PLACE_ID_RE = '/\b(ChIJ[A-Za-z0-9_-]{23})\b/';

    /** Hexadecimal (hasta 16 dígitos) → 8 bytes little-endian */
    private static function le8(string $hex): string
    {
        $hex = str_pad(strtolower($hex), 16, '0', STR_PAD_LEFT);
        return strrev(hex2bin($hex));
    }

    private static function placeIdFromHex(string $a, string $b): string
    {
        return Util::b64url("\x0a\x12\x09" . self::le8($a) . "\x11" . self::le8($b));
    }

    /** Decimal de un número sin signo de 64 bits dado en hexadecimal */
    private static function hexToDec(string $hex): string
    {
        $dec = '0';
        foreach (str_split(strtolower(ltrim($hex, '0') ?: '0')) as $h) {
            $dec = bcadd(bcmul($dec, '16'), (string) hexdec($h));
        }
        return $dec;
    }

    private static function decToHex(string $dec): string
    {
        $hex = '';
        do {
            $hex = dechex((int) bcmod($dec, '16')) . $hex;
            $dec = bcdiv($dec, '16', 0);
        } while (bccomp($dec, '0') > 0);
        return $hex;
    }

    private static function cidFromPlaceId(string $pid): ?string
    {
        $bin = Util::b64urlDecode($pid);
        if (strlen($bin) !== 20 || ord($bin[0]) !== 0x0a || ord($bin[11]) !== 0x11) return null;
        return self::hexToDec(bin2hex(strrev(substr($bin, 12, 8))));
    }

    private static function safeDecode(string $s): string
    {
        $r = rawurldecode($s);
        return mb_check_encoding($r, 'UTF-8') ? $r : $s;
    }

    private static function extract(string $text): array
    {
        $t = self::safeDecode(self::safeDecode($text));
        $out = [];
        if (preg_match('/(?:place_id[:=]|placeid=|"place_id":")(ChIJ[A-Za-z0-9_-]{23})/', $t, $m) || preg_match(self::PLACE_ID_RE, $t, $m)) $out['placeId'] = $m[1];
        if (preg_match_all('/0x([0-9a-f]{1,16}):0x([0-9a-f]{1,16})/i', $t, $all, PREG_SET_ORDER)) {
            foreach ($all as [, $a, $b]) {
                if (preg_match('/^0+$/', $a)) { $out['cid'] ??= self::hexToDec($b); continue; }
                if (empty($out['placeId'])) $out['placeId'] = self::placeIdFromHex($a, $b);
                break;
            }
        }
        if (preg_match('/[?&]cid=(\d{5,20})/', $t, $m) || preg_match('/ludocid[=%3D]+(\d{5,20})/', $t, $m)) $out['cid'] = $m[1];
        if (preg_match('/\/maps\/place\/([^\/@?#]+)/', $t, $m)) $out['name'] = trim(str_replace('+', ' ', $m[1]));
        return $out;
    }

    public static function reviewLinks(string $placeId): array
    {
        return [
            'placeId' => $placeId,
            'reviewUrl' => "https://search.google.com/local/writereview?placeid={$placeId}",
            'reviewsUrl' => "https://search.google.com/local/reviews?placeid={$placeId}",
            'mapsUrl' => "https://www.google.com/maps/place/?q=place_id:{$placeId}",
        ];
    }

    private static function fetch(string $url, bool $follow = false)
    {
        return Http::withOptions(['allow_redirects' => $follow ? ['max' => 6] : false])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
                'Accept-Language' => 'es-MX,es;q=0.9',
                'Cookie' => 'CONSENT=YES+cb; SOCS=CAESEwgDEgk0ODE3Nzk3MjQaAmVzIAEaBgiA_LyaBg',
            ])->timeout(8)->get($url);
    }

    private static function host(string $url): string { return strtolower((string) parse_url($url, PHP_URL_HOST)); }

    /** Resuelve una URL relativa (Location) contra la actual */
    private static function resolve(string $loc, string $base): string
    {
        if (preg_match('#^https?://#i', $loc)) return $loc;
        $p = parse_url($base);
        if (str_starts_with($loc, '//')) return ($p['scheme'] ?? 'https') . ':' . $loc;
        if (str_starts_with($loc, '/')) return ($p['scheme'] ?? 'https') . '://' . $p['host'] . $loc;
        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . rtrim(dirname($p['path'] ?? '/'), '/') . '/' . $loc;
    }

    public static function resolvePlace($input): array
    {
        $raw = trim((string) ($input ?? ''));
        if ($raw === '') return ['error' => 'Pega el enlace del negocio en Google Maps.'];
        if (strlen($raw) > 4000) return ['error' => 'El enlace es demasiado largo.'];
        if (preg_match('/^ChIJ[A-Za-z0-9_-]{23}$/', $raw)) return self::reviewLinks($raw) + ['cid' => self::cidFromPlaceId($raw), 'name' => null];

        if (preg_match('/https?:\/\/[^\s]+/i', $raw, $m)) $raw = $m[0];
        if (!preg_match('/^https?:\/\//i', $raw)) $raw = 'https://' . $raw;
        if (!filter_var($raw, FILTER_VALIDATE_URL) && !parse_url($raw, PHP_URL_HOST)) return ['error' => 'Eso no parece un enlace válido.'];
        $url = $raw;
        if (!preg_match(self::GOOGLE_HOST, self::host($url))) return ['error' => 'El enlace tiene que ser de Google Maps (maps.app.goo.gl, google.com/maps…).'];

        $found = self::extract($url);
        $name = $found['name'] ?? null;
        for ($hop = 0; $hop < self::MAX_HOPS && empty($found['placeId']); $hop++) {
            try { $res = self::fetch($url); } catch (\Throwable) { break; }
            $loc = $res->header('Location');
            if ($res->status() >= 300 && $res->status() < 400 && $loc) {
                $next = self::resolve($loc, $url);
                if (!preg_match(self::GOOGLE_HOST, self::host($next)) || !str_starts_with(strtolower($next), 'https:')) break;
                $url = $next;
                $f = self::extract($url);
                $found = array_merge($found, array_filter($f));
                $name ??= $f['name'] ?? null;
                continue;
            }
            $html = substr($res->body(), 0, 2000000);
            $f = self::extract($html);
            if (!empty($f['placeId'])) $found['placeId'] = $f['placeId'];
            if (empty($found['cid']) && !empty($f['cid'])) $found['cid'] = $f['cid'];
            if (!$name) {
                if (preg_match('/<meta[^>]+(?:property|itemprop)="(?:og:title|name)"[^>]+content="([^"]{2,200})"/i', $html, $og) || preg_match('/<title>([^<]{2,200})<\/title>/i', $html, $og))
                    $name = trim(preg_replace('/\s*[·\-–|]\s*Google Maps\s*$/iu', '', html_entity_decode($og[1])));
            }
            break;
        }
        if (empty($found['placeId']) && !empty($found['cid'])) {
            try {
                $html = self::fetch("https://maps.google.com/maps?cid={$found['cid']}&output=embed&hl=es", true)->body();
                $hexCid = self::decToHex($found['cid']);
                if (preg_match(self::PLACE_ID_RE, $html, $pid) && self::cidFromPlaceId($pid[1]) === $found['cid']) $found['placeId'] = $pid[1];
                elseif (preg_match('/0x([0-9a-f]{1,16}):0x0*' . $hexCid . '\b/i', $html, $pair) && !preg_match('/^0+$/', $pair[1])) $found['placeId'] = self::placeIdFromHex($pair[1], $hexCid);
                if (!$name && preg_match('/<title>([^<]{2,200})<\/title>/i', $html, $t)) $name = trim(preg_replace('/\s*[·\-–|]\s*Google Maps\s*$/iu', '', html_entity_decode($t[1])));
            } catch (\Throwable) {}
        }
        if (empty($found['placeId'])) {
            return ['error' => 'No encontré el negocio en ese enlace. Abre el negocio en Google Maps, pulsa «Compartir» → «Copiar enlace» y pégalo aquí. También sirve la dirección larga de la barra del navegador.'];
        }
        if ($name && preg_match('/^(google maps|maps)$/i', $name)) $name = null;
        return self::reviewLinks($found['placeId']) + ['cid' => $found['cid'] ?? self::cidFromPlaceId($found['placeId']), 'name' => $name ? mb_substr(self::safeDecode($name), 0, 120) : null];
    }
}
