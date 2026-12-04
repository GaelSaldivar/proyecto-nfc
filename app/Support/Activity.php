<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Registro de actividad: quién cambió qué y cuándo. actor: 'admin' | 'cliente' | 'sistema' | 'mcp' (asistente). Si falla, no detiene la petición. */
class Activity
{
    public const DAYS = 365;

    public static function log(?Request $req, string $actor, string $action, ?string $code = null, $detail = null): void
    {
        try {
            $device = null;
            if ($req) {
                $d = Util::parseDevice((string) $req->userAgent());
                $device = "{$d['browser']} · {$d['os']}";
            }
            DB::table('activity')->insert([
                'at' => Util::now(), 'actor' => $actor, 'action' => $action, 'code' => $code,
                'detail' => $detail === null ? null : mb_substr((string) $detail, 0, 400),
                'ip' => $req ? Util::clientIp($req) : null, 'country' => Util::country($req), 'device' => $device,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
