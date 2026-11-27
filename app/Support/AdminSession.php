<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sesiones del panel guardadas en la base (se pueden cerrar a distancia).
 * La cookie lleva 32 bytes aleatorios; en la base solo se guarda su SHA-256.
 */
class AdminSession
{
    public const DAYS = 14;        // duración máxima
    public const IDLE_DAYS = 7;    // se cierra sola si no la usas en estos días
    public const COOKIE = '__Host-qr_session';

    public static function create(Request $req): \Symfony\Component\HttpFoundation\Cookie
    {
        $token = Util::b64url(random_bytes(32));
        $t = Util::ms();
        DB::table('admin_sessions')->where('expires', '<', $t)->orWhere('last_seen', '<', $t - self::IDLE_DAYS * 86400000)->delete();
        DB::table('admin_sessions')->insert([
            'id' => Crypto::sha256hex($token), 'created' => $t, 'last_seen' => $t, 'expires' => $t + self::DAYS * 86400000,
            'ip' => Util::clientIp($req), 'country' => Util::country($req), 'ua' => mb_substr((string) $req->userAgent(), 0, 300), 'pw_fp' => Crypto::pwFingerprint(),
        ]);
        return Cookies::make(self::COOKIE, $token, self::DAYS * 86400);
    }

    /** Sesión del administrador o null (una sola consulta por petición) */
    public static function get(Request $req): ?object
    {
        if ($req->attributes->has('qr_admin_session')) return $req->attributes->get('qr_admin_session');
        $s = null;
        $token = $req->cookies->get(self::COOKIE);
        if ($token && strlen($token) <= 64 && config('qr.admin_password') && config('qr.session_secret')) {
            $row = DB::table('admin_sessions')->where('id', Crypto::sha256hex($token))->first();
            $t = Util::ms();
            if ($row && $row->expires > $t && $row->last_seen > $t - self::IDLE_DAYS * 86400000 && hash_equals($row->pw_fp ?? '', Crypto::pwFingerprint())) {
                $s = $row;
                if ($t - $row->last_seen > 5 * 60000) {
                    DB::table('admin_sessions')->where('id', $row->id)->update(['last_seen' => $t, 'ip' => Util::clientIp($req), 'country' => Util::country($req)]);
                }
            }
        }
        $req->attributes->set('qr_admin_session', $s);
        return $s;
    }

    public static function isAdmin(Request $req): bool
    {
        return (bool) self::get($req);
    }
}
