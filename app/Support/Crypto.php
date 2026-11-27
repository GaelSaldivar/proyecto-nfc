<?php

namespace App\Support;

/**
 * Criptografía del sitio: tokens firmados, contraseñas
 * cifradas (AES-GCM) o con hash (PBKDF2) y firmas de los enlaces de reporte.
 */
class Crypto
{
    public const PW_ITER = 10000;

    public static function secret(): string { return (string) config('qr.session_secret'); }
    public static function adminPassword(): string { return (string) config('qr.admin_password'); }

    public static function sha256(string $s): string { return hash('sha256', $s, true); }
    public static function sha256hex(string $s): string { return hash('sha256', $s); }

    public static function sign(string $purpose, string $value): string
    {
        return Util::b64url(hash_hmac('sha256', "{$purpose}|{$value}", self::secret() . self::adminPassword(), true));
    }

    /** Compara dos secretos sin revelar nada por el tiempo de respuesta */
    public static function sameSecret(string $a, string $b): bool
    {
        return hash_equals(self::sha256($a), self::sha256($b));
    }

    /** token firmado = <valor>.<firma>, donde <valor> empieza por la fecha de caducidad (ms) */
    public static function makeToken(string $purpose, string $value): string
    {
        return $value . '.' . self::sign($purpose, $value);
    }

    public static function readToken(string $purpose, ?string $token): ?string
    {
        if (!$token || strlen($token) > 300) return null;
        $i = strrpos($token, '.');
        if ($i === false) return null;
        $value = substr($token, 0, $i);
        if (!hash_equals(self::sign($purpose, $value), substr($token, $i + 1))) return null;
        $exp = explode('.', $value)[0];
        if (!is_numeric($exp) || (float) $exp <= Util::ms()) return null;
        return $value;
    }

    // ---------- contraseñas del acceso de cliente ----------
    public static function isHashedPw($v): bool { return is_string($v) && str_starts_with($v, 'pbkdf2$'); }
    public static function isSealedPw($v): bool { return is_string($v) && str_starts_with($v, 'enc$'); }

    public static function hashClientPw(string $pw, ?string $saltB64 = null, int $iter = self::PW_ITER): string
    {
        $salt = $saltB64 !== null ? Util::b64urlDecode($saltB64) : random_bytes(16);
        $pepper = self::sha256('pw-pepper|' . self::secret());
        $bits = hash_pbkdf2('sha256', $pw, $salt . $pepper, $iter, 32, true);
        return 'pbkdf2$' . $iter . '$' . Util::b64url($salt) . '$' . Util::b64url($bits);
    }

    private static function sealKey(): string { return self::sha256('pw-seal|' . self::secret()); }

    public static function sealPw(string $pw): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($pw, 'aes-256-gcm', self::sealKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        return 'enc$' . Util::b64url($iv) . '$' . Util::b64url($ct . $tag);   // como WebCrypto: el tag va al final
    }

    public static function openPw($stored): ?string
    {
        if (!$stored || self::isHashedPw($stored)) return null;
        if (!self::isSealedPw($stored)) return $stored;   // guardada antes de cifrarlas
        $parts = explode('$', $stored);
        if (count($parts) !== 3) return null;
        $iv = Util::b64urlDecode($parts[1]);
        $data = Util::b64urlDecode($parts[2]);
        if (strlen($data) < 16) return null;
        $plain = openssl_decrypt(substr($data, 0, -16), 'aes-256-gcm', self::sealKey(), OPENSSL_RAW_DATA, $iv, substr($data, -16));
        return $plain === false ? null : $plain;
    }

    public static function checkClientPw(string $input, $stored): bool
    {
        if (!$stored || $input === '') return false;
        if (!self::isHashedPw($stored)) {
            $plain = self::openPw($stored);
            return $plain !== null && $plain !== '' && self::sameSecret($input, $plain);
        }
        $parts = explode('$', $stored);
        $h = self::hashClientPw($input, $parts[2] ?? '', (int) ($parts[1] ?? 0) ?: self::PW_ITER);
        return hash_equals($stored, $h);
    }

    public static function validClientPassword(string $pw, string $user): ?string
    {
        $len = mb_strlen($pw);
        if ($len < 8 || $len > 64) return 'La contraseña debe tener entre 8 y 64 caracteres.';
        if (count(array_unique(mb_str_split($pw))) < 4) return 'La contraseña es demasiado simple: usa letras y números variados.';
        if (($user !== '' && str_contains(mb_strtolower($pw), mb_strtolower($user))) || preg_match('/^(12345678|password|contrase|qwerty)/i', $pw)) return 'Esa contraseña es muy fácil de adivinar.';
        return null;
    }

    // ---------- enlaces de reporte ----------
    public static function reportSig(string $kind, string $id, string $month): string
    {
        return substr(Util::b64url(hash_hmac('sha256', "{$kind}|{$id}|{$month}", 'report|' . self::secret(), true)), 0, 22);
    }

    public static function reportUrl(string $base, string $kind, string $id, string $month): string
    {
        return $base . '/reporte/' . $kind . '/' . Util::encodeURIComponent($id) . '/' . $month . '/' . self::reportSig($kind, $id, $month);
    }

    // ---------- sesiones del panel ----------
    public static function pwFingerprint(): string
    {
        return self::sha256hex('fp|' . self::secret() . '|' . self::adminPassword());
    }
}
