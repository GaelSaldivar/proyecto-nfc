<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * Cookies propias (sin el cifrado de cookies de Laravel): __Host-, HttpOnly, Secure, SameSite=Lax, Path=/.
 * Los navegadores aceptan cookies «Secure» en http://localhost, así que también funcionan en desarrollo.
 */
class Cookies
{
    public static function make(string $name, string $value, int $maxAge): Cookie
    {
        return Cookie::create($name, $value, $maxAge > 0 ? time() + $maxAge : 1, '/', null, true, true, true, Cookie::SAMESITE_LAX);
    }

    public static function clear(string $name): Cookie
    {
        return self::make($name, '', 0);
    }
}
