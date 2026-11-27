<?php

namespace App\Views;

use App\Support\Pdf;
use App\Support\Report;
use App\Support\Util;

/** Reporte mensual para el cliente: página con gráficas y el mismo reporte como PDF (A4). */
class ReportPage
{
    private static function e($s): string { return Util::esc($s); }

    public static function html(array $d, string $pdfUrl = ''): string
    {
        $md = Report::model($d);
        ['y' => $y, 'mo' => $mo, 'nDays' => $nDays, 'isCurrent' => $isCurrent, 'days' => $days, 'best' => $best, 'lines' => $lines, 'kpis' => $kpis] = $md;
        $nf = fn ($n) => Util::nf($n);
        $mName = Report::MONTHS[$mo - 1];
        $max = max(1, ...array_column($days, 'n'));
        $W = 620; $H = 150; $bw = $W / $nDays;
        $bars = '';
        foreach ($days as $i => $x) {
            $h = $x['n'] ? max(2, $x['n'] / $max * ($H - 18)) : 0;
            $bars .= '<rect x="' . number_format($i * $bw + $bw * .16, 1, '.', '') . '" y="' . number_format($H - $h, 1, '.', '') . '" width="' . number_format($bw * .68, 1, '.', '') . '" height="' . number_format($h, 1, '.', '') . '" rx="2" fill="' . ($x['i'] === $best['i'] && $best['n'] ? 'var(--c)' : 'color-mix(in oklab,var(--c) 45%,#fff)') . '"><title>' . $x['i'] . ' de ' . $mName . ': ' . $nf($x['n']) . '</title></rect>';
        }
        $wmax = max(1, ...$d['weekdays']);
        $hmax = max(1, ...$d['hours']);
        $os = array_slice(array_values(array_filter($d['os'], fn ($x) => $x['n'])), 0, 4);
        $kpi = fn ($k) => '<div class="rounded-2xl bg-white p-4 ring-1 ring-zinc-200/80 print:ring-zinc-300"><p class="text-xs font-medium text-zinc-500">' . $k[0] . '</p><p class="mt-1.5 text-[1.9rem] leading-none font-extrabold tracking-tight tabular-nums">' . $k[1] . '</p>' . ($k[2] ? '<p class="mt-1.5 text-xs text-zinc-500">' . $k[2] . '</p>' : '') . '</div>';
        $box = fn ($title, $html) => '<section class="rounded-2xl bg-white p-5 ring-1 ring-zinc-200/80 break-inside-avoid print:ring-zinc-300"><h2 class="text-sm font-bold">' . $title . '</h2><div class="mt-4">' . $html . '</div></section>';
        $wd = '<div class="flex h-36 items-end gap-2">';
        foreach ([1, 2, 3, 4, 5, 6, 0] as $i) {
            $n = $d['weekdays'][$i];
            $wd .= '<div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5"><span class="text-[11px] font-semibold tabular-nums text-zinc-600">' . ($n ? $nf($n) : '') . '</span><span class="w-full rounded-t-lg" style="height:' . Util::num(max($n ? 4 : 1, $n / $wmax * 100)) . '%;background:' . ($n === $wmax && $wmax > 0 ? 'var(--c)' : '#c7d2fe') . '"></span><span class="text-[11px] text-zinc-500">' . Report::WD_SHORT[$i] . '</span></div>';
        }
        $wd .= '</div>';
        $hours = '<div class="grid grid-cols-12 gap-1">';
        foreach ($d['hours'] as $h => $n) $hours .= '<div title="' . $h . ':00 · ' . $nf($n) . '" class="aspect-square rounded-md" style="background:color-mix(in oklab,var(--c) ' . ($n ? (int) round(12 + $n / $hmax * 88) : 4) . '%,#fff)"></div>';
        $hours .= '</div>
        <div class="mt-2 flex justify-between text-[11px] text-zinc-400"><span>0:00</span><span>6:00</span><span>12:00</span><span>18:00</span><span>23:00</span></div>
        <p class="mt-3 text-xs text-zinc-500">Más oscuro = más lecturas a esa hora.</p>';
        $bar = fn ($l, $n) => '<div class="mb-3"><div class="mb-1 flex justify-between text-sm"><span>' . $l . '</span><span class="font-semibold tabular-nums">' . $nf($n) . ' · ' . Report::pct($n, $d['total']) . ' %</span></div><div class="h-2 overflow-hidden rounded-full bg-zinc-100"><div class="h-full rounded-full bg-(--c)" style="width:' . Report::pct($n, $d['total']) . '%"></div></div></div>';
        $sources = $bar('Código QR', $d['sources']['qr'] ?? 0) . $bar('Chip NFC', $d['sources']['nfc'] ?? 0);
        $phones = $os ? implode('', array_map(fn ($x) => $bar(self::e($x['k'] === 'iOS' ? 'iPhone' : ($x['k'] ?: 'Otro')), $x['n']), $os)) : '<p class="text-sm text-zinc-400">Sin datos este mes.</p>';
        $codes = '';
        if (count($d['codes']) > 1) {
            $rows = '';
            foreach ($d['codes'] as $c) $rows .= '<tr><td class="py-2 pr-3"><span class="font-medium">' . self::e($c['name']) . '</span> <span class="font-mono text-xs text-zinc-400">' . self::e($c['code']) . '</span></td><td class="py-2 pr-3 text-zinc-500">' . (Report::KIND[$c['kind']] ?? '') . '</td><td class="py-2 text-right font-semibold tabular-nums">' . $nf($c['n']) . '</td></tr>';
            $codes = $box('Por código', '<table class="w-full text-sm"><thead><tr class="text-left text-xs text-zinc-500"><th class="pb-2 font-medium">Código</th><th class="pb-2 font-medium">Tipo</th><th class="pb-2 text-right font-medium">Lecturas</th></tr></thead>
      <tbody class="divide-y divide-zinc-100">' . $rows . '</tbody></table>');
        }
        return '<!doctype html><html lang="es"><head>' . Html::head() . '
<title>Reporte de ' . self::e($mName) . ' ' . $y . ' · ' . self::e($d['title']) . '</title>
<style>@page{size:A4;margin:12mm}@media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}</style>
</head>
<body class="min-h-dvh bg-[#f3f4f6] text-zinc-900 print:bg-white" style="--c:#4f46e5">
<main class="mx-auto w-full max-w-3xl px-4 py-6 sm:py-10 print:max-w-none print:p-0">
  <div class="mb-4 flex items-center justify-end gap-2 print:hidden">
    <a href="' . self::e($pdfUrl) . '" class="inline-flex items-center gap-2 rounded-xl bg-zinc-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-zinc-700">
      <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>Descargar PDF</a>
  </div>
  <header class="relative overflow-hidden rounded-[1.75rem] bg-[#0c0c11] p-6 text-white sm:p-8 print:rounded-2xl">
    <div class="pointer-events-none absolute -top-24 -right-16 size-72 rounded-full bg-indigo-600/40 blur-3xl"></div>
    <p class="relative text-[11px] font-semibold tracking-[.3em] text-indigo-300 uppercase">Reporte mensual' . ($isCurrent ? ' · en curso' : '') . '</p>
    <h1 class="relative mt-2 text-[2.2rem] leading-[1.05] font-extrabold tracking-[-.025em] capitalize sm:text-[2.6rem]">' . self::e($mName) . ' ' . $y . '</h1>
    <p class="relative mt-2 text-lg font-medium text-white/85">' . self::e($d['title']) . '</p>
    ' . (count($d['codes']) > 1 ? '<p class="relative mt-1 text-sm text-white/55">' . count($d['codes']) . ' códigos</p>' : '') . '
  </header>

  <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    ' . implode('', array_map($kpi, $kpis)) . '
  </div>

  <section class="mt-4 rounded-2xl bg-indigo-50 p-5 ring-1 ring-indigo-600/10 break-inside-avoid">
    <h2 class="text-sm font-bold text-indigo-950">En resumen</h2>
    <ul class="mt-3 space-y-2 text-[15px] leading-relaxed text-indigo-950/85">' . implode('', array_map(fn ($l) => '<li class="flex gap-2.5"><span class="mt-2 size-1.5 shrink-0 rounded-full bg-indigo-500"></span><span>' . $l . '</span></li>', $lines)) . '</ul>
  </section>

  <div class="mt-4 space-y-4">
    ' . $box('Lecturas por día', '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="h-40 w-full" preserveAspectRatio="none" role="img" aria-label="Lecturas por día del mes"><line x1="0" y1="' . ($H - .5) . '" x2="' . $W . '" y2="' . ($H - .5) . '" stroke="#e4e4e7"/>' . $bars . '</svg>
      <div class="mt-1.5 flex justify-between text-[11px] text-zinc-400"><span>1</span><span>' . (int) ceil($nDays / 2) . '</span><span>' . $nDays . '</span></div>') . '
    <div class="grid gap-4 sm:grid-cols-2">
      ' . $box('Por día de la semana', $wd) . '
      ' . $box('Por hora del día', $hours) . '
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      ' . $box('Cómo lo abrieron', $sources) . '
      ' . $box('Teléfonos', $phones) . '
    </div>
    ' . $codes . '
  </div>
  <p class="mt-8 text-center text-xs text-zinc-400">Las lecturas repetidas de un mismo teléfono en menos de un minuto y las de robots no se cuentan.<br>Reporte generado por <b>Skyzo</b> · skyzotecnology.online</p>
</main>
</body></html>';
    }

    // ---------- PDF ----------
    private const INDIGO = '#4f46e5', INDIGO_SOFT = '#c7d2fe', INK = '#18181b', GRAY = '#71717a', LIGHT = '#a1a1aa', LINE = '#e4e4e7';

    private static function mix(float $t): string
    {
        return '#' . implode('', array_map(fn ($v) => str_pad(dechex((int) round(255 + ($v - 255) * $t)), 2, '0', STR_PAD_LEFT), [79, 70, 229]));
    }

    /** «Tu código se abrió <b>12 veces</b>…» → palabras con su estilo, repartidas en renglones */
    private static function wrapRich(string $html, float $size, float $maxW): array
    {
        $words = [];
        foreach (array_filter(preg_split('/(<b>.*?<\/b>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE), fn ($p) => $p !== '') as $part) {
            $b = str_starts_with($part, '<b>');
            $text = html_entity_decode(preg_replace('/<\/?b>/', '', $part), ENT_QUOTES);
            $toks = array_values(array_filter(preg_split('/\s+/u', $text), fn ($t) => $t !== ''));
            foreach ($toks as $i => $t) $words[] = ['t' => $t, 'b' => $b, 'w' => Pdf::textWidth($t, $size, $b), 'glue' => $i === 0 && !preg_match('/^\s/u', $text)];
        }
        $space = Pdf::textWidth(' ', $size);
        $rows = [[]];
        $x = 0;
        foreach ($words as $w) {
            $gap = $w['glue'] ? 0 : $space;
            $r = count($rows) - 1;
            if ($rows[$r] && $x + $gap + $w['w'] > $maxW) { $rows[] = []; $x = 0; $r++; }
            elseif ($rows[$r]) $x += $gap;
            $rows[$r][] = $w + ['x' => $x];
            $x += $w['w'];
        }
        return $rows;
    }

    public static function pdf(array $d): string
    {
        $md = Report::model($d);
        ['y' => $year, 'mo' => $mo, 'nDays' => $nDays, 'isCurrent' => $isCurrent, 'days' => $days, 'best' => $best, 'lines' => $lines, 'kpis' => $kpis] = $md;
        $nf = fn ($n) => Util::nf($n);
        $mName = Report::MONTHS[$mo - 1];
        $doc = new Pdf(595.28, 841.89, "Reporte de {$mName} {$year} - {$d['title']}");
        $M = 40; $CW = $doc->width - $M * 2; $BOTTOM = $doc->height - 44;
        $y = $M;
        $page = function () use ($doc, &$y, $M) { $doc->addPage(); $y = $M; };
        $need = function ($h) use (&$y, $BOTTOM, $page) { if ($y + $h > $BOTTOM) $page(); };
        $page();

        // Encabezado
        $doc->rect($M, $y, $CW, 104, ['fill' => '#0c0c11', 'r' => 16]);
        $doc->text('REPORTE MENSUAL' . ($isCurrent ? ' · EN CURSO' : ''), $M + 22, $y + 28, ['size' => 7.5, 'bold' => true, 'color' => '#a5b4fc', 'spacing' => 1.6]);
        $doc->text(mb_strtoupper(mb_substr($mName, 0, 1)) . mb_substr($mName, 1) . " {$year}", $M + 22, $y + 60, ['size' => 27, 'bold' => true, 'color' => '#ffffff']);
        $doc->text($doc->fit($d['title'], 12.5, $CW - 44), $M + 22, $y + 84, ['size' => 12.5, 'color' => '#d4d4d8']);
        if (count($d['codes']) > 1) $doc->text(count($d['codes']) . ' códigos', $M + $CW - 22, $y + 28, ['size' => 8.5, 'color' => self::LIGHT, 'align' => 'right']);
        $y += 116;

        // Indicadores
        $kw = ($CW - 30) / 4;
        foreach ($kpis as $i => [$label, $value, $sub]) {
            $x = $M + $i * ($kw + 10);
            $doc->rect($x, $y, $kw, 66, ['fill' => '#ffffff', 'stroke' => self::LINE, 'r' => 10]);
            $doc->text($doc->fit($label, 8, $kw - 24), $x + 12, $y + 18, ['size' => 8, 'color' => self::GRAY]);
            $doc->text($doc->fit($value, 20, $kw - 24, true), $x + 12, $y + 42, ['size' => 20, 'bold' => true, 'color' => self::INK]);
            if ($sub) $doc->text($doc->fit($sub, 7.5, $kw - 24), $x + 12, $y + 56, ['size' => 7.5, 'color' => self::GRAY]);
        }
        $y += 78;

        // En resumen
        $size = 10; $lh = 14.5;
        $wrapped = array_map(fn ($l) => self::wrapRich($l, $size, $CW - 52), $lines);
        $boxH = 40 + array_sum(array_map('count', $wrapped)) * $lh;
        $need($boxH);
        $doc->rect($M, $y, $CW, $boxH, ['fill' => '#eef2ff', 'stroke' => '#dfe3fb', 'r' => 12]);
        $doc->text('En resumen', $M + 18, $y + 22, ['size' => 10, 'bold' => true, 'color' => '#1e1b4b']);
        $ly = $y + 42;
        foreach ($wrapped as $rows) {
            $doc->rect($M + 20, $ly - 6.5, 4.5, 4.5, ['fill' => '#6366f1', 'r' => 2.25]);
            foreach ($rows as $row) { foreach ($row as $w) $doc->text($w['t'], $M + 32 + $w['x'], $ly, ['size' => $size, 'bold' => $w['b'], 'color' => '#312e81']); $ly += $lh; }
        }
        $y += $boxH + 12;

        $box = function ($x, $w, $h, $title) use ($doc, &$y) { $doc->rect($x, $y, $w, $h, ['fill' => '#ffffff', 'stroke' => self::LINE, 'r' => 12]); $doc->text($title, $x + 16, $y + 22, ['size' => 10, 'bold' => true, 'color' => self::INK]); };

        // Lecturas por día
        $need(162);
        $box($M, $CW, 162, 'Lecturas por día');
        $cx = $M + 16; $cw = $CW - 32; $top = $y + 38; $ch = 96; $max = max(1, ...array_column($days, 'n')); $bw = $cw / $nDays;
        $doc->line($cx, $top + $ch, $cx + $cw, $top + $ch, self::LINE);
        foreach ($days as $i => $x) {
            if (!$x['n']) continue;
            $h = max(1.5, $x['n'] / $max * ($ch - 6));
            $doc->rect($cx + $i * $bw + $bw * .16, $top + $ch - $h, $bw * .68, $h, ['fill' => $x['i'] === $best['i'] ? self::INDIGO : '#a5b4fc', 'r' => 1.5]);
        }
        $doc->text('1', $cx, $top + $ch + 14, ['size' => 7.5, 'color' => self::LIGHT]);
        $doc->text((string) (int) ceil($nDays / 2), $cx + $cw / 2, $top + $ch + 14, ['size' => 7.5, 'color' => self::LIGHT, 'align' => 'center']);
        $doc->text((string) $nDays, $cx + $cw, $top + $ch + 14, ['size' => 7.5, 'color' => self::LIGHT, 'align' => 'right']);
        if ($best['n']) $doc->text('Máximo en un día: ' . $nf($best['n']), $M + $CW - 16, $y + 22, ['size' => 7.5, 'color' => self::GRAY, 'align' => 'right']);
        $y += 174;

        // Día de la semana y hora
        $half = ($CW - 12) / 2;
        $need(152);
        $box($M, $half, 152, 'Por día de la semana');
        $wmax = max(1, ...$d['weekdays']); $cx = $M + 16; $cw = $half - 32; $top = $y + 48; $ch = 72; $bw = $cw / 7;
        foreach ([1, 2, 3, 4, 5, 6, 0] as $k => $i) {
            $n = $d['weekdays'][$i];
            $h = $n ? max(3, $n / $wmax * $ch) : 1.5;
            $x = $cx + $k * $bw;
            $doc->rect($x + $bw * .14, $top + $ch - $h, $bw * .72, $h, ['fill' => $n && $n === $wmax ? self::INDIGO : self::INDIGO_SOFT, 'r' => $n ? 3 : 0.75]);
            if ($n) $doc->text($nf($n), $x + $bw / 2, $top + $ch - $h - 4, ['size' => 7, 'bold' => true, 'color' => '#52525b', 'align' => 'center']);
            $doc->text(Report::WD_SHORT[$i], $x + $bw / 2, $top + $ch + 13, ['size' => 7.5, 'color' => self::GRAY, 'align' => 'center']);
        }
        $box($M + $half + 12, $half, 152, 'Por hora del día');
        $hmax = max(1, ...$d['hours']); $cx = $M + $half + 28; $cw = $half - 32; $gap = 3; $cell = ($cw - $gap * 11) / 12;
        foreach ($d['hours'] as $h => $n) $doc->rect($cx + ($h % 12) * ($cell + $gap), $y + 38 + intdiv($h, 12) * ($cell + $gap), $cell, $cell, ['fill' => self::mix($n ? 0.12 + $n / $hmax * 0.88 : 0.05), 'r' => 3]);
        $ty = $y + 38 + 2 * ($cell + $gap) + 12;
        $doc->text('Arriba de 0:00 a 11:00 · abajo de 12:00 a 23:00', $cx, $ty, ['size' => 7, 'color' => self::LIGHT]);
        $doc->text('Más oscuro = más lecturas a esa hora.', $cx, $ty + 12, ['size' => 7.5, 'color' => self::GRAY]);
        $y += 164;

        // Cómo lo abrieron y teléfonos
        $os = array_slice(array_values(array_filter($d['os'], fn ($x) => $x['n'])), 0, 4);
        $h2 = max(2, count($os)) * 26 + 40;
        $barList = function ($x, $w, $items) use ($doc, &$y, $d, $nf) {
            $by = $y + 44;
            foreach ($items as [$l, $n]) {
                $doc->text($doc->fit($l, 9, $w - 120), $x + 16, $by, ['size' => 9, 'color' => self::INK]);
                $doc->text($nf($n) . ' · ' . Report::pct($n, $d['total']) . ' %', $x + $w - 16, $by, ['size' => 9, 'bold' => true, 'color' => self::INK, 'align' => 'right']);
                $doc->rect($x + 16, $by + 6, $w - 32, 5, ['fill' => '#f4f4f5', 'r' => 2.5]);
                if ($n) $doc->rect($x + 16, $by + 6, max(5, ($w - 32) * Report::pct($n, $d['total']) / 100), 5, ['fill' => self::INDIGO, 'r' => 2.5]);
                $by += 26;
            }
        };
        $need($h2);
        $box($M, $half, $h2, 'Cómo lo abrieron');
        $barList($M, $half, [['Código QR', $d['sources']['qr'] ?? 0], ['Chip NFC', $d['sources']['nfc'] ?? 0]]);
        $box($M + $half + 12, $half, $h2, 'Teléfonos');
        if ($os) $barList($M + $half + 12, $half, array_map(fn ($x) => [$x['k'] === 'iOS' ? 'iPhone' : ($x['k'] ?: 'Otro'), $x['n']], $os));
        else $doc->text('Sin datos este mes.', $M + $half + 28, $y + 44, ['size' => 9, 'color' => self::LIGHT]);
        $y += $h2 + 14;

        // Por código (puede ocupar varias páginas)
        if (count($d['codes']) > 1) {
            $head = function () use ($doc, &$y, $M, $CW) {
                $doc->text('Por código', $M, $y + 12, ['size' => 10, 'bold' => true, 'color' => self::INK]);
                $doc->text('Código', $M, $y + 32, ['size' => 8, 'color' => self::GRAY]);
                $doc->text('Tipo', $M + $CW - 140, $y + 32, ['size' => 8, 'color' => self::GRAY]);
                $doc->text('Lecturas', $M + $CW, $y + 32, ['size' => 8, 'color' => self::GRAY, 'align' => 'right']);
                $y += 38;
            };
            $need(80); $head();
            foreach ($d['codes'] as $c) {
                if ($y + 20 > $BOTTOM) { $page(); $head(); }
                $doc->line($M, $y, $M + $CW, $y, '#f4f4f5');
                $name = $doc->fit($c['name'], 9, $CW - 240, true);
                $doc->text($name, $M, $y + 14, ['size' => 9, 'bold' => true, 'color' => self::INK]);
                $doc->text($c['code'], $M + Pdf::textWidth($name, 9, true) + 6, $y + 14, ['size' => 7.5, 'color' => self::LIGHT]);
                $doc->text(Report::KIND[$c['kind']] ?? '', $M + $CW - 140, $y + 14, ['size' => 9, 'color' => self::GRAY]);
                $doc->text($nf($c['n']), $M + $CW, $y + 14, ['size' => 9, 'bold' => true, 'color' => self::INK, 'align' => 'right']);
                $y += 20;
            }
            $y += 8;
        }
        $need(34);
        $doc->text('Las lecturas repetidas de un mismo teléfono en menos de un minuto y las de robots no se cuentan.', $doc->width / 2, $y + 14, ['size' => 7.5, 'color' => self::LIGHT, 'align' => 'center']);
        $doc->text('Reporte generado por Skyzo · skyzotecnology.online', $doc->width / 2, $y + 26, ['size' => 7.5, 'color' => self::LIGHT, 'align' => 'center']);
        return $doc->output();
    }
}
