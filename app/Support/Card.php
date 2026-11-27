<?php

namespace App\Support;

/** Tarjeta de presentación digital: validación de datos y archivo de contacto (vCard). */
class Card
{
    public const TEXT = [
        'name' => 80, 'person' => 80, 'title' => 80, 'tagline' => 300, 'phone' => 30, 'whatsapp' => 30, 'email' => 120, 'website' => 300,
        'address' => 200, 'maps' => 600, 'hours' => 300, 'instagram' => 200, 'facebook' => 200, 'tiktok' => 200, 'linkedin' => 200, 'x' => 200, 'youtube' => 200,
        // «Tarjeta»: datos para recibir transferencias (nunca CVV, vencimiento ni NIP)
        'bankName' => 60, 'bankHolder' => 80, 'bankCard' => 30, 'bankClabe' => 30, 'bankAccount' => 30, 'bankNote' => 200,
    ];
    private const CLABE_BANKS = ['002' => 'Banamex', '012' => 'BBVA', '014' => 'Santander', '021' => 'HSBC', '030' => 'BanBajío', '036' => 'Inbursa', '044' => 'Scotiabank',
        '058' => 'Banregio', '062' => 'Afirme', '072' => 'Banorte', '127' => 'Banco Azteca', '137' => 'BanCoppel', '638' => 'Nu', '722' => 'Mercado Pago'];
    // [clave, etiqueta, plantilla del enlace]
    public const SOCIALS = [
        ['instagram', 'Instagram', 'https://instagram.com/%s'],
        ['facebook', 'Facebook', 'https://facebook.com/%s'],
        ['tiktok', 'TikTok', 'https://www.tiktok.com/@%s'],
        ['linkedin', 'LinkedIn', 'https://www.linkedin.com/in/%s'],
        ['x', 'X (Twitter)', 'https://x.com/%s'],
        ['youtube', 'YouTube', 'https://www.youtube.com/@%s'],
    ];
    private const EMAIL_RE = '/^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]{2,}$/';
    private const PHONE_RE = '/^[0-9+()\-.\s]{7,30}$/';

    public static function digits($s): string { return preg_replace('/\D/', '', (string) ($s ?? '')); }

    private static function luhn(string $n): bool
    {
        $s = 0;
        $len = strlen($n);
        for ($i = 0; $i < $len; $i++) {
            $d = (int) $n[$len - 1 - $i];
            if ($i % 2) { $d *= 2; if ($d > 9) $d -= 9; }
            $s += $d;
        }
        return $s % 10 === 0;
    }

    private static function clabeOk(string $c): bool
    {
        $w = [3, 7, 1];
        $s = 0;
        for ($i = 0; $i < 17; $i++) $s += ((int) $c[$i] * $w[$i % 3]) % 10;
        return (10 - ($s % 10)) % 10 === (int) $c[17];
    }

    public static function network(string $n): string
    {
        return preg_match('/^4/', $n) ? 'VISA' : (preg_match('/^(5[1-5]|2[2-7])/', $n) ? 'Mastercard' : (preg_match('/^3[47]/', $n) ? 'AMEX' : ''));
    }

    public static function bankFromClabe($c): string { return self::CLABE_BANKS[substr((string) $c, 0, 3)] ?? ''; }
    public static function hasBank(?array $c): bool { return $c && (!empty($c['bankCard']) || !empty($c['bankClabe']) || !empty($c['bankAccount'])); }

    public static function httpUrl($v): ?string
    {
        $v = trim((string) ($v ?? ''));
        if ($v === '') return '';
        if (!preg_match('/^https?:\/\//i', $v)) $v = 'https://' . $v;
        $u = Util::normalizeUrl($v);
        if ($u === null || !preg_match('/^https?:/i', $u)) return null;
        return $u;
    }

    private static function socialUrl(string $key, $v): ?string
    {
        $v = trim((string) ($v ?? ''));
        if ($v === '') return '';
        if (preg_match('/^https?:\/\//i', $v) || preg_match('/\.(com|net|org)\//i', $v)) return self::httpUrl($v);
        $user = preg_replace('/^@/', '', $v);
        if (!preg_match('/^[A-Za-z0-9._-]{1,60}$/', $user)) return null;
        foreach (self::SOCIALS as [$k, , $tpl]) if ($k === $key) return sprintf($tpl, $user);
        return null;
    }

    /** WhatsApp: con 10 dígitos se asume México (+52) */
    public static function waNumber($s): string
    {
        $d = self::digits($s);
        return strlen($d) === 10 ? '52' . $d : $d;
    }

    /** Limpia y valida. Devuelve ['card' => …] o ['error' => …]. */
    public static function sanitize($input): array
    {
        $src = is_array($input) ? $input : [];
        $c = [];
        foreach (self::TEXT as $k => $max) {
            $v = trim(preg_replace('/\r\n?/', "\n", is_scalar($src[$k] ?? null) ? (string) $src[$k] : ''));
            if (mb_strlen($v) > $max) return ['error' => "El campo «{$k}» es demasiado largo (máximo {$max} caracteres)."];
            $c[$k] = $v;
        }
        if ($c['name'] === '') return ['error' => 'Escribe el nombre del negocio.'];
        foreach (['phone', 'whatsapp'] as $k) {
            if ($c[$k] !== '' && !preg_match(self::PHONE_RE, $c[$k])) return ['error' => 'El ' . ($k === 'phone' ? 'teléfono' : 'WhatsApp') . ' no parece válido.'];
        }
        if ($c['email'] !== '' && !preg_match(self::EMAIL_RE, $c['email'])) return ['error' => 'El correo no parece válido.'];
        foreach (['website', 'maps'] as $k) {
            $u = self::httpUrl($c[$k]);
            if ($u === null) return ['error' => 'El enlace de ' . ($k === 'website' ? 'sitio web' : 'Google Maps') . ' no es válido.'];
            $c[$k] = $u;
        }
        foreach (self::SOCIALS as [$k, $label]) {
            $u = self::socialUrl($k, $c[$k]);
            if ($u === null) return ['error' => "El usuario o enlace de {$label} no es válido."];
            $c[$k] = $u;
        }
        $c['bankCard'] = self::digits($c['bankCard']);
        $c['bankClabe'] = self::digits($c['bankClabe']);
        $c['bankAccount'] = self::digits($c['bankAccount']);
        $bc = strlen($c['bankCard']);
        if ($bc && !($bc >= 15 && $bc <= 16 && self::luhn($c['bankCard']))) return ['error' => 'El número de tarjeta no es válido: revisa los 16 dígitos.'];
        if ($c['bankClabe'] !== '' && !(strlen($c['bankClabe']) === 18 && self::clabeOk($c['bankClabe']))) return ['error' => 'La CLABE no es válida: debe tener 18 dígitos y el último es de control. Revísala.'];
        $ba = strlen($c['bankAccount']);
        if ($ba && ($ba < 6 || $ba > 20)) return ['error' => 'El número de cuenta no parece válido.'];
        if ($c['bankName'] === '' && $c['bankClabe'] !== '') $c['bankName'] = self::bankFromClabe($c['bankClabe']);
        $c['color'] = is_string($src['color'] ?? null) && preg_match(Util::COLOR_RE, $src['color']) ? $src['color'] : '#4f46e5';
        $c['style'] = in_array($src['style'] ?? null, ['moderno', 'elegante', 'clasica'], true) ? $src['style'] : 'moderno';
        foreach (['photoKey', 'coverKey'] as $k) {
            if (is_string($src[$k] ?? null) && preg_match('/^p\/[A-Za-z0-9_-]+\/[a-z0-9]+$/', $src[$k])) $c[$k] = $src[$k];
        }
        return ['card' => $c];
    }

    public static function parse(?string $s): ?array
    {
        if (!$s) return null;
        $v = json_decode($s, true);
        return is_array($v) ? $v : null;
    }

    public static function mapsLink(array $c): string
    {
        return ($c['maps'] ?? '') ?: (($c['address'] ?? '') ? 'https://www.google.com/maps/search/?api=1&query=' . Util::encodeURIComponent($c['address']) : '');
    }

    /** Teléfono en formato internacional (10 dígitos = México) */
    public static function intlPhone($p): string
    {
        $s = trim((string) $p);
        $d = self::digits($s);
        return str_starts_with($s, '+') ? '+' . $d : (strlen($d) === 10 ? '+52' . $d : $d);
    }

    public static function telLink($p): string { return 'tel:' . self::intlPhone($p); }

    // ---------- archivo de contacto (vCard 3.0) ----------
    private static function vEsc($s): string
    {
        $s = str_replace('\\', '\\\\', (string) $s);
        $s = str_replace("\n", '\\n', $s);
        return preg_replace('/([,;])/', '\\\\$1', $s);
    }

    private static function fold(string $line): string
    {
        $ch = mb_str_split($line);
        $out = [];
        $n = count($ch);
        for ($i = 0; $i < $n; $i += $i ? 74 : 75) $out[] = ($i ? ' ' : '') . implode('', array_slice($ch, $i, $i ? 74 : 75));
        return implode("\r\n", $out ?: ['']);
    }

    public static function vcard(array $c, string $cardUrl, ?array $photo): string
    {
        $L = ['BEGIN:VCARD', 'VERSION:3.0'];
        $fn = ($c['person'] ?? '') ?: $c['name'];
        array_push($L, 'N:;' . self::vEsc($fn) . ';;;', 'FN:' . self::vEsc($fn), 'ORG:' . self::vEsc($c['name']));
        if (!empty($c['title'])) $L[] = 'TITLE:' . self::vEsc($c['title']);
        if (!empty($c['phone'])) $L[] = 'TEL;TYPE=WORK,VOICE:' . self::intlPhone($c['phone']);
        if (!empty($c['whatsapp']) && self::digits($c['whatsapp']) !== self::digits($c['phone'] ?? '')) $L[] = 'TEL;TYPE=CELL:+' . self::waNumber($c['whatsapp']);
        if (!empty($c['email'])) $L[] = 'EMAIL;TYPE=INTERNET,WORK:' . self::vEsc($c['email']);
        if (!empty($c['website'])) $L[] = 'URL;TYPE=WORK:' . self::vEsc($c['website']);
        $L[] = 'URL:' . self::vEsc($cardUrl);
        if (!empty($c['address'])) $L[] = 'ADR;TYPE=WORK:;;' . self::vEsc($c['address']) . ';;;;';
        $note = implode("\n\n", array_filter([$c['tagline'] ?? '', !empty($c['hours']) ? 'Horario: ' . $c['hours'] : '']));
        if ($note !== '') $L[] = 'NOTE:' . self::vEsc($note);
        foreach (self::SOCIALS as [$k, $label]) {
            if (!empty($c[$k])) array_push($L, "X-SOCIALPROFILE;TYPE={$k}:" . self::vEsc($c[$k]), 'URL;TYPE=' . explode(' ', $label)[0] . ':' . self::vEsc($c[$k]));
        }
        if ($photo) $L[] = 'PHOTO;ENCODING=b;TYPE=' . ($photo['type'] === 'image/png' ? 'PNG' : 'JPEG') . ':' . $photo['base64'];
        $L[] = 'END:VCARD';
        return implode("\r\n", array_map([self::class, 'fold'], $L)) . "\r\n";
    }

    public static function imgUrl(string $code, ?string $key): ?string
    {
        if (!$key) return null;
        $parts = explode('/', $key);
        return "/p/{$code}/" . end($parts);
    }
}
