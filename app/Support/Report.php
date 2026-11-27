<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Reporte mensual: datos (lecturas del mes), cálculos y frases. La página y el PDF están en App\Views\ReportPage. */
class Report
{
    public const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    public const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    public const WD_SHORT = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    public const KIND = ['url' => 'Enlace', 'file' => 'Archivo', 'card' => 'Tarjeta', 'menu' => 'Menú', 'wifi' => 'Wi-Fi', 'empty' => 'Sin contenido'];
    public const MONTH_RE = '/^20\d\d-(0[1-9]|1[0-2])$/';

    /** Fecha y hora de Torreón (UTC−6) a partir de la columna ISO «at» (expresión SQL de MySQL) */
    public static function mxSql(string $col = 'at', int $minutes = -360): string
    {
        $m = (int) $minutes;
        return "DATE_ADD(CAST(LEFT({$col}, 19) AS DATETIME), INTERVAL {$m} MINUTE)";
    }

    public static function monthLabel(string $m): string
    {
        [$y, $mo] = array_map('intval', explode('-', $m));
        return self::MONTHS[$mo - 1] . " de {$y}";
    }

    public static function prevMonth(string $m): string
    {
        [$y, $mo] = array_map('intval', explode('-', $m));
        return $mo === 1 ? ($y - 1) . '-12' : sprintf('%d-%02d', $y, $mo - 1);
    }

    public static function currentMonth(): string
    {
        return gmdate('Y-m', time() - 6 * 3600);
    }

    /** Límites del mes en UTC (00:00 de México = 06:00 UTC) */
    public static function monthRange(string $m): array
    {
        [$y, $mo] = array_map('intval', explode('-', $m));
        return [Util::now(gmmktime(6, 0, 0, $mo, 1, $y)), Util::now(gmmktime(6, 0, 0, $mo + 1, 1, $y))];
    }

    public static function pct($a, $b): int { return $b ? (int) round($a / $b * 100) : 0; }

    /** Lecturas del mes de una lista de códigos [{code, name, kind}] */
    public static function data(string $title, array $codes, string $month): array
    {
        [$start, $end] = self::monthRange($month);
        [$pstart] = self::monthRange(self::prevMonth($month));
        $d = ['title' => $title, 'month' => $month, 'total' => 0, 'prevTotal' => 0, 'days' => [], 'weekdays' => array_fill(0, 7, 0), 'hours' => array_fill(0, 24, 0),
            'sources' => ['qr' => 0, 'nfc' => 0], 'os' => [], 'codes' => []];
        $per = [];
        $os = [];
        $mx = self::mxSql();
        foreach (Util::chunks(array_map(fn ($c) => $c['code'], $codes)) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $q = fn ($sel, $a = null, $b = null) => DB::select("SELECT {$sel} AS k, COUNT(*) AS n FROM scans WHERE code IN ({$marks}) AND at >= ? AND at < ? GROUP BY k", [...$chunk, $a ?? $start, $b ?? $end]);
            foreach ($q("DATE_FORMAT({$mx}, '%Y-%m-%d')") as $r) $d['days'][$r->k] = ($d['days'][$r->k] ?? 0) + $r->n;
            foreach ($q("DAYOFWEEK({$mx}) - 1") as $r) $d['weekdays'][(int) $r->k] += $r->n;
            foreach ($q("HOUR({$mx})") as $r) $d['hours'][(int) $r->k] += $r->n;
            foreach ($q("COALESCE(source, 'qr')") as $r) $d['sources'][$r->k === 'nfc' ? 'nfc' : 'qr'] += $r->n;
            foreach ($q("COALESCE(os, 'Otro')") as $r) $os[$r->k] = ($os[$r->k] ?? 0) + $r->n;
            foreach ($q('code') as $r) $per[$r->k] = $r->n;
            foreach ($q("'todo'", $pstart, $start) as $r) $d['prevTotal'] += $r->n;
        }
        $d['total'] = $d['sources']['qr'] + $d['sources']['nfc'];
        $d['os'] = [];
        foreach ($os as $k => $n) $d['os'][] = ['k' => $k, 'n' => $n];
        usort($d['os'], fn ($a, $b) => $b['n'] <=> $a['n']);
        $d['codes'] = array_map(fn ($c) => $c + ['n' => $per[$c['code']] ?? 0], $codes);
        usort($d['codes'], fn ($a, $b) => $b['n'] <=> $a['n']);
        return $d;
    }

    /** Cálculos y frases que comparten la página y el PDF */
    public static function model(array $d): array
    {
        [$y, $mo] = array_map('intval', explode('-', $d['month']));
        $nDays = (int) gmdate('t', gmmktime(0, 0, 0, $mo, 1, $y));
        $todayTs = time() - 6 * 3600;
        $isCurrent = $d['month'] === gmdate('Y-m', $todayTs);
        $elapsed = $isCurrent ? (int) gmdate('j', $todayTs) : $nDays;
        $days = [];
        for ($i = 1; $i <= $nDays; $i++) {
            $k = sprintf('%s-%02d', $d['month'], $i);
            $days[] = ['i' => $i, 'k' => $k, 'n' => $d['days'][$k] ?? 0];
        }
        $best = ['n' => 0, 'i' => 0];
        foreach ($days as $x) if ($x['n'] > $best['n']) $best = $x;
        $avg = $d['total'] / max(1, $elapsed);
        $change = $d['prevTotal'] ? (int) round(($d['total'] - $d['prevTotal']) / $d['prevTotal'] * 100) : null;
        $prevName = self::MONTHS[($mo + 10) % 12];
        $mName = self::MONTHS[$mo - 1];
        $nf = fn ($n) => Util::nf($n);
        $wdOf = fn ($day) => self::WEEKDAYS[(int) gmdate('w', gmmktime(0, 0, 0, $mo, $day, $y))];

        $lines = [];
        if (!$d['total']) $lines[] = $isCurrent ? 'Este mes todavía no hay lecturas. Revisa que el código esté a la vista de tus clientes.' : 'Este mes no hubo lecturas.';
        else {
            $lines[] = 'Tu código se abrió <b>' . $nf($d['total']) . ' ' . ($d['total'] === 1 ? 'vez' : 'veces') . "</b> en {$mName}" . ($isCurrent ? ' (en lo que va del mes)' : '') . '.';
            if ($change !== null && !$isCurrent) $lines[] = $change >= 0 ? "Son <b>{$change} % más</b> que en {$prevName} (" . $nf($d['prevTotal']) . ').' : 'Son ' . abs($change) . " % menos que en {$prevName} (" . $nf($d['prevTotal']) . ').';
            elseif (!$d['prevTotal'] && !$isCurrent) $lines[] = "Es el primer mes con lecturas: en {$prevName} no hubo.";
            $wd = [];
            foreach ($d['weekdays'] as $i => $n) if ($n) $wd[] = ['i' => $i, 'n' => $n];
            usort($wd, fn ($a, $b) => $b['n'] <=> $a['n']);
            if (count($wd) >= 2) $lines[] = 'Los días con más visitas fueron el <b>' . self::WEEKDAYS[$wd[0]['i']] . '</b> y el <b>' . self::WEEKDAYS[$wd[1]['i']] . '</b> (' . self::pct($wd[0]['n'] + $wd[1]['n'], $d['total']) . ' % de las lecturas).';
            elseif (count($wd) === 1) $lines[] = 'Casi todas las visitas fueron en <b>' . self::WEEKDAYS[$wd[0]['i']] . '</b>.';
            if ($best['n'] > 1) $lines[] = 'Tu mejor día fue el <b>' . $wdOf($best['i']) . ' ' . $best['i'] . '</b>, con ' . $nf($best['n']) . ' lecturas.';
            $bh = 0; $bv = -1;
            for ($h = 0; $h < 24; $h++) { $v = $d['hours'][$h] + $d['hours'][($h + 1) % 24]; if ($v > $bv) { $bv = $v; $bh = $h; } }
            if ($bv > 1) $lines[] = "La hora con más movimiento: de <b>{$bh}:00 a " . (($bh + 2) % 24) . ':00</b>.';
            if ($d['sources']['nfc']) $lines[] = self::pct($d['sources']['nfc'], $d['total']) . ' % llegó acercando el teléfono al chip NFC.';
        }
        $bestDay = $best['n'] ? $wdOf($best['i']) : '';
        $avgTxt = $avg >= 10 ? $nf(round($avg)) : str_replace('.0', '', number_format($avg, 1, '.', ''));
        $kpis = [
            ['Lecturas del mes', $nf($d['total']), $isCurrent ? "{$elapsed} de {$nDays} días" : ''],
            $isCurrent ? ['Mes anterior', $nf($d['prevTotal']), "lecturas en {$prevName}"]
                : ["vs. {$prevName}", $change === null ? '—' : (($change > 0 ? '+' : '') . $change . ' %'), $nf($d['prevTotal']) . " en {$prevName}"],
            ['Promedio diario', $avgTxt, 'lecturas por día'],
            ['Mejor día', $best['n'] ? (string) $best['i'] : '—', $best['n'] ? "{$bestDay} · " . $nf($best['n']) . ' lecturas' : 'sin lecturas'],
        ];
        return compact('y', 'mo', 'nDays', 'isCurrent', 'days', 'best', 'lines', 'kpis');
    }
}
