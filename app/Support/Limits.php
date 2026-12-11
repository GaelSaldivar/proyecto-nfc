<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Límites de intentos.
 *  1) Límites rápidos por minuto → RateLimiter de Laravel (caché).
 *  2) Bloqueos escalonados guardados en la tabla login_attempts (persisten y escalan).
 */
class Limits
{
    public const MIN = 60000;

    // nombre => [intentos, segundos]
    private const LIMITERS = [
        'AUTH_LIMITER' => [10, 60],        // inicio de sesión, acceso de clientes, reportes
        'SCAN_LIMITER' => [1, 60],         // 1 lectura por minuto por IP y código
        'SCAN_IP_LIMITER' => [30, 60],     // 30 lecturas por minuto por IP
        'UPLOAD_LIMITER' => [5, 60],       // subidas de archivos
        'MENU_PHOTO_LIMITER' => [40, 60],  // fotos del menú
        'WRITE_LIMITER' => [60, 60],       // cambios del dueño por código
        'MCP_LIMITER' => [60, 60],         // consultas al servidor MCP
        'ASSISTANT_LIMITER' => [20, 60],   // preguntas al Asistente del panel
        'MENU_AI_LIMITER' => [3, 60],      // lecturas de «Menú desde foto» por código (cada una llama a la IA)
        'MENU_CHAT_LIMITER' => [8, 60],    // preguntas al chat del menú público por comensal (IP) y código
        'MENU_DESCRIBE_LIMITER' => [12, 60], // «Escribir con IA» (descripción de un platillo) por código
    ];

    public static function allow(string $name, string $key): bool
    {
        [$max, $decay] = self::LIMITERS[$name] ?? [60, 60];
        $k = 'qr:' . $name . ':' . $key;
        try {
            if (RateLimiter::tooManyAttempts($k, $max)) return false;
            RateLimiter::hit($k, $decay);
        } catch (\Throwable $e) {
            report($e);
        }
        return true;
    }

    public static function isLocked(string $key): bool
    {
        $until = DB::table('login_attempts')->where('ip', $key)->value('until');
        return $until && $until > Util::ms();
    }

    /** Devuelve true si este fallo provoca un bloqueo */
    public static function registerFail(string $key, int $max, int $lockMs): bool
    {
        $n = (int) (DB::table('login_attempts')->where('ip', $key)->value('n') ?? 0) + 1;
        $lock = $n >= $max;
        DB::table('login_attempts')->upsert(
            [['ip' => $key, 'n' => $lock ? 0 : $n, 'until' => $lock ? Util::ms() + $lockMs : 0]],
            ['ip'], ['n', 'until']
        );
        return $lock;
    }

    public static function clearFails(string $key): void
    {
        DB::table('login_attempts')->where('ip', $key)->delete();
    }

    /** Suma 1 al contador de la clave y devuelve el nuevo valor (p. ej. fotos del día) */
    public static function increment(string $key): int
    {
        // upsert funciona igual en MySQL y en SQLite (pruebas)
        DB::table('login_attempts')->upsert([['ip' => $key, 'n' => 1, 'until' => 0]], ['ip'], ['n' => DB::raw('login_attempts.n + 1')]);
        return (int) DB::table('login_attempts')->where('ip', $key)->value('n');
    }
}
