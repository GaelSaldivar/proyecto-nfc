<?php

namespace App\Support;

/**
 * Código de tipo «Wi-Fi»: datos de la red. Ningún navegador permite que una página conecte el teléfono a una red,
 * por eso la página muestra la contraseña con un botón para copiarla y un QR «directo» (formato WIFI:).
 */
class Wifi
{
    public const SECURITY = ['WPA' => 'WPA / WPA2 / WPA3', 'WEP' => 'WEP (antigua)', 'nopass' => 'Sin contraseña (red abierta)'];

    private static function text($v, int $max): string
    {
        return mb_substr(trim(preg_replace('/[\r\n\t]+/', ' ', is_scalar($v) ? (string) $v : '')), 0, $max);
    }

    public static function sanitize($src): array
    {
        $src = is_array($src) ? $src : [];
        $ssid = self::text($src['ssid'] ?? '', 32);
        $security = is_string($src['security'] ?? null) && array_key_exists($src['security'], self::SECURITY) ? $src['security'] : 'WPA';
        $password = $security === 'nopass' ? '' : mb_substr(preg_replace('/[\r\n]/', '', is_scalar($src['password'] ?? null) ? (string) $src['password'] : ''), 0, 64);
        if ($ssid === '') return ['error' => 'Escribe el nombre de la red Wi-Fi.'];
        $len = mb_strlen($password);
        if ($security === 'WPA' && !($len >= 8 && $len <= 63) && !preg_match('/^[0-9a-fA-F]{64}$/', $password))
            return ['error' => 'La contraseña de una red WPA tiene de 8 a 63 caracteres.'];
        if ($security === 'WEP' && !in_array($len, [5, 13], true) && !preg_match('/^([0-9a-fA-F]{10}|[0-9a-fA-F]{26})$/', $password))
            return ['error' => 'Una contraseña WEP tiene 5 o 13 caracteres (o 10 o 26 dígitos hexadecimales).'];
        $hidden = $src['hidden'] ?? null;
        return ['wifi' => [
            'ssid' => $ssid, 'password' => $password, 'security' => $security,
            'hidden' => $hidden === true || $hidden === '1' || $hidden === 'on',
            'place' => self::text($src['place'] ?? '', 80),
            'note' => self::text($src['note'] ?? '', 200),
            'color' => is_string($src['color'] ?? null) && preg_match(Util::COLOR_RE, $src['color']) ? $src['color'] : '#0f766e',
        ]];
    }

    public static function parse(?string $s): ?array
    {
        if (!$s) return null;
        $v = json_decode($s, true);
        return is_array($v) ? $v : null;
    }

    /** Texto del QR «directo» de Wi-Fi */
    public static function string(array $w): string
    {
        $e = fn ($s) => preg_replace('/([\\\\;,:"])/', '\\\\$1', (string) $s);
        $h = !empty($w['hidden']) ? 'H:true;' : '';
        return ($w['security'] ?? 'WPA') === 'nopass'
            ? 'WIFI:T:nopass;S:' . $e($w['ssid']) . ';' . $h . ';'
            : 'WIFI:T:' . $w['security'] . ';S:' . $e($w['ssid']) . ';P:' . $e($w['password']) . ';' . $h . ';';
    }
}
