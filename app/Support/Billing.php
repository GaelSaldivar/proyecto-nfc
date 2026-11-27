<?php

namespace App\Support;

/** Cobranza: planes mensuales o anuales, estados de pago y suspensión. Fechas = días de Torreón (UTC−6) YYYY-MM-DD. */
class Billing
{
    public const PERIODS = ['mensual' => 'Mensual', 'anual' => 'Anual'];
    public const METHODS = ['Efectivo', 'Transferencia', 'Tarjeta', 'Depósito', 'Otro'];
    public const DATE_RE = '/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';
    public const STATUS = ['al_corriente' => 'Al corriente', 'por_vencer' => 'Por vencer', 'vencido' => 'Vencido', 'suspendido' => 'Suspendido', 'pausado' => 'Cobro pausado'];
    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private static function ms(string $d): int
    {
        return gmmktime(0, 0, 0, (int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
    }

    public static function daysBetween(string $a, string $b): int
    {
        return (int) round((self::ms($b) - self::ms($a)) / 86400);
    }

    public static function addDays(string $d, int $n): string
    {
        return gmdate('Y-m-d', self::ms($d) + $n * 86400);
    }

    /** Suma meses o años respetando el día de cobro (31 → 30 o 28/29 en meses cortos) */
    public static function addPeriods(string $date, string $period, int $n = 1, $anchor = null): string
    {
        $m0 = (int) substr($date, 5, 2) - 1 + ($period === 'anual' ? 12 : 1) * $n;
        $Y = (int) substr($date, 0, 4) + intdiv($m0 - (($m0 % 12 + 12) % 12), 12);
        $M = (($m0 % 12) + 12) % 12;
        $last = (int) gmdate('t', gmmktime(0, 0, 0, $M + 1, 1, $Y));
        $day = min((int) ($anchor ?: (int) substr($date, 8, 2)), $last);
        return sprintf('%04d-%02d-%02d', $Y, $M + 1, $day);
    }

    /** Estado: al corriente · por vencer (≤ 7 días) · vencido (en días de gracia) · suspendido · pausado */
    public static function status($p, ?string $t = null): array
    {
        $p = (array) $p;
        $t ??= Util::todayMx();
        if (empty($p['active'])) return ['key' => 'pausado', 'days' => null];
        $d = self::daysBetween($t, $p['next_due']);
        if ($d > 7) return ['key' => 'al_corriente', 'days' => $d];
        if ($d >= 0) return ['key' => 'por_vencer', 'days' => $d];
        if (-$d <= (int) $p['grace_days'] || empty($p['auto_suspend'])) return ['key' => 'vencido', 'days' => $d];
        return ['key' => 'suspendido', 'days' => $d];
    }

    /** ¿El código debe mostrar «Servicio suspendido»? (fila de qrs unida con su plan) */
    public static function suspended($r): bool
    {
        if (!$r) return false;
        $r = (array) $r;
        if (empty($r['plan_next_due'])) return false;
        return self::status(['active' => $r['plan_active'], 'next_due' => $r['plan_next_due'], 'grace_days' => $r['plan_grace'], 'auto_suspend' => $r['plan_auto']])['key'] === 'suspendido';
    }

    public static function fmtDay(?string $d): string
    {
        if (!$d) return '';
        return (int) substr($d, 8, 2) . ' ' . self::MONTHS[(int) substr($d, 5, 2) - 1] . ' ' . substr($d, 0, 4);
    }

    public static function money($n): string
    {
        return Menu::fmtMoney((float) ($n ?? 0), 'MXN');
    }

    /** Valida los datos de un plan. Devuelve ['plan' => …] o ['error' => …]. */
    public static function planFields(array $src, array $base = []): array
    {
        $v = array_merge($base, $src);
        $name = mb_substr(trim((string) ($v['name'] ?? '')), 0, 80);
        if ($name === '') return ['error' => 'Escribe un nombre para el plan (por ejemplo «Menú y Wi-Fi»).'];
        $period = is_string($v['period'] ?? null) && array_key_exists($v['period'], self::PERIODS) ? $v['period'] : null;
        if (!$period) return ['error' => 'Elige si el plan es mensual o anual.'];
        $raw = preg_replace('/[$,\s]/', '', (string) ($v['amount'] ?? ''));
        if ($raw === '' || !is_numeric($raw)) return ['error' => 'El monto no es válido.'];
        $amount = round((float) $raw, 2);
        if (!($amount >= 0 && $amount <= 1e6)) return ['error' => 'El monto no es válido.'];
        $next = (string) ($v['next_due'] ?? $v['nextDue'] ?? '');
        if (array_key_exists('nextDue', $src)) $next = (string) $src['nextDue'];
        if (!preg_match(self::DATE_RE, $next)) return ['error' => 'Elige la fecha del próximo pago.'];
        $graceRaw = $v['grace_days'] ?? $v['graceDays'] ?? 5;
        if (array_key_exists('graceDays', $src)) $graceRaw = $src['graceDays'];
        if (!is_numeric($graceRaw)) return ['error' => 'Los días de gracia van de 0 a 60.'];
        $grace = (int) round((float) $graceRaw);
        if (!($grace >= 0 && $grace <= 60)) return ['error' => 'Los días de gracia van de 0 a 60.'];
        $bool = function ($a, $b, bool $d) {
            $x = $a ?? $b;
            return $x === null ? $d : (bool) $x;
        };
        $auto = array_key_exists('autoSuspend', $src) ? $src['autoSuspend'] : ($v['auto_suspend'] ?? null);
        return ['plan' => [
            'name' => $name, 'period' => $period, 'amount' => Util::num($amount), 'next_due' => $next, 'grace_days' => $grace,
            'anchor_day' => !empty($v['anchor_day']) && $next === ($base['next_due'] ?? null) ? (int) $v['anchor_day'] : (int) substr($next, 8, 2),
            'auto_suspend' => $bool($auto, null, true) ? 1 : 0,
            'active' => $bool($v['active'] ?? null, null, true) ? 1 : 0,
            'notes' => mb_substr(trim(preg_replace('/\r\n?/', "\n", (string) ($v['notes'] ?? ''))), 0, 500) ?: null,
        ]];
    }
}
