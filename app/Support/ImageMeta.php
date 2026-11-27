<?php

namespace App\Support;

/**
 * Quita los datos ocultos de las fotos (EXIF, XMP, IPTC, comentarios): ubicación GPS, modelo del teléfono, fecha, etc.
 * Solo se conserva la orientación de las JPG, para que una foto tomada con el teléfono de lado no salga girada.
 * Si el archivo tiene una estructura que no se reconoce, se devuelve tal cual (nunca se rompe una imagen).
 */
class ImageMeta
{
    public static function strip(string $bytes, string $type): string
    {
        try {
            $r = match ($type) {
                'image/jpeg' => self::jpeg($bytes),
                'image/png' => self::png($bytes),
                'image/webp' => self::webp($bytes),
                default => null,
            };
            return $r ?? $bytes;
        } catch (\Throwable) {
            return $bytes;
        }
    }

    private static function u8(string $s, int $i): int { return ord($s[$i]); }

    private static function exifOrientation(string $u, int $start, int $len): int
    {
        $s = $start + 4;
        if ($len < 16 || substr($u, $s, 4) !== 'Exif') return 0;
        $t = $s + 6;
        $le = self::u8($u, $t) === 0x49;
        $r16 = fn ($o) => $le ? (self::u8($u, $o) | (self::u8($u, $o + 1) << 8)) : ((self::u8($u, $o) << 8) | self::u8($u, $o + 1));
        $r32 = fn ($o) => $le
            ? (self::u8($u, $o) | (self::u8($u, $o + 1) << 8) | (self::u8($u, $o + 2) << 16) | (self::u8($u, $o + 3) << 24))
            : ((self::u8($u, $o) << 24) | (self::u8($u, $o + 1) << 16) | (self::u8($u, $o + 2) << 8) | self::u8($u, $o + 3));
        $end = $start + 2 + $len;
        $ifd = $t + $r32($t + 4);
        if ($ifd + 2 > $end) return 0;
        $n = $r16($ifd);
        for ($k = 0; $k < $n; $k++) {
            $e = $ifd + 2 + $k * 12;
            if ($e + 12 > $end) return 0;
            if ($r16($e) === 0x0112) {
                $v = $r16($e + 8);
                return $v >= 1 && $v <= 8 ? $v : 0;
            }
        }
        return 0;
    }

    private static function orientationApp1(int $v): string
    {
        $body = [0x45, 0x78, 0x69, 0x66, 0, 0, 0x4d, 0x4d, 0, 0x2a, 0, 0, 0, 8, 0, 1, 0x01, 0x12, 0, 3, 0, 0, 0, 1, 0, $v, 0, 0, 0, 0, 0, 0];
        return pack('C*', 0xff, 0xe1, 0, count($body) + 2, ...$body);
    }

    private static function jpeg(string $u): ?string
    {
        $len = strlen($u);
        if ($len < 4 || self::u8($u, 0) !== 0xff || self::u8($u, 1) !== 0xd8) return null;
        $out = [substr($u, 0, 2)];
        $i = 2;
        $orientation = 0;
        while ($i + 4 <= $len) {
            if (self::u8($u, $i) !== 0xff) return null;
            $mk = self::u8($u, $i + 1);
            if ($mk === 0xff) { $i++; continue; }
            if ($mk === 0xda || $mk === 0xd9) {
                if ($orientation > 1) array_splice($out, 1, 0, [self::orientationApp1($orientation)]);
                $out[] = substr($u, $i);
                return implode('', $out);
            }
            if (($mk >= 0xd0 && $mk <= 0xd7) || $mk === 0x01) { $out[] = substr($u, $i, 2); $i += 2; continue; }
            $sl = (self::u8($u, $i + 2) << 8) | self::u8($u, $i + 3);
            if ($sl < 2 || $i + 2 + $sl > $len) return null;
            if ($mk === 0xe1) { if (!$orientation) $orientation = self::exifOrientation($u, $i, $sl); }
            elseif ($mk === 0xed || $mk === 0xfe) { /* IPTC y comentarios: fuera */ }
            else $out[] = substr($u, $i, 2 + $sl);
            $i += 2 + $sl;
        }
        return null;
    }

    private static function png(string $u): ?string
    {
        if (substr($u, 0, 8) !== "\x89PNG\r\n\x1a\n") return null;
        $drop = ['tEXt', 'iTXt', 'zTXt', 'eXIf', 'tIME'];
        $out = [substr($u, 0, 8)];
        $i = 8;
        $len = strlen($u);
        while ($i + 12 <= $len) {
            $cl = unpack('N', substr($u, $i, 4))[1];
            $type = substr($u, $i + 4, 4);
            $next = $i + 12 + $cl;
            if ($next > $len) return null;
            if (!in_array($type, $drop, true)) $out[] = substr($u, $i, $next - $i);
            $i = $next;
            if ($type === 'IEND') return implode('', $out);
        }
        return null;
    }

    private static function webp(string $u): ?string
    {
        if (substr($u, 0, 4) !== 'RIFF' || substr($u, 8, 4) !== 'WEBP') return null;
        $out = [];
        $i = 12;
        $vp8x = -1;
        $len = strlen($u);
        while ($i + 8 <= $len) {
            $t = substr($u, $i, 4);
            $cl = unpack('V', substr($u, $i + 4, 4))[1];
            $next = $i + 8 + $cl + ($cl & 1);
            if ($next > $len + 1) return null;
            if ($t !== 'EXIF' && $t !== 'XMP ') {
                if ($t === 'VP8X') $vp8x = count($out);
                $out[] = substr($u, $i, min($next, $len) - $i);
            }
            $i = $next;
        }
        if ($vp8x >= 0 && strlen($out[$vp8x]) > 8) {
            $out[$vp8x][8] = chr(ord($out[$vp8x][8]) & ~0x0c);   // ya no hay EXIF ni XMP
        }
        $body = implode('', $out);
        return 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
    }
}
