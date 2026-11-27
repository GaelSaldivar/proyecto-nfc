<?php

namespace App\Views;

use App\Support\Card;
use App\Support\Util;

/** Página pública de la tarjeta de presentación: estilos «moderno», «elegante» y «clasica». */
class CardPage
{
    public const STYLES = ['moderno', 'elegante', 'clasica'];

    private static function e($s): string { return Util::esc($s); }
    private static function i(string $n, string $c = 'size-5'): string { return Html::cicon($n, $c); }

    private static function hostOf(string $u): string
    {
        $h = parse_url($u, PHP_URL_HOST);
        return $h ? preg_replace('/^www\./', '', $h) : $u;
    }

    private static function group($s, int $n = 4): string
    {
        return preg_replace('/(.{' . $n . '})(?=.)/u', '$1 ', (string) $s);
    }

    private const CHEVRON = '<svg class="size-4 shrink-0 opacity-40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>';
    private const STREETS = '<svg class="absolute inset-0 size-full" viewBox="0 0 320 140" preserveAspectRatio="xMidYMid slice" aria-hidden="true" fill="none" stroke="currentColor">
  <g stroke-width="10" opacity=".55"><path d="M-10 92 C60 80 120 104 190 86 S300 60 340 70"/><path d="M118 -10 L136 150"/></g>
  <g stroke-width="4" opacity=".4"><path d="M-10 30 L340 46"/><path d="M40 -10 L28 150"/><path d="M230 -10 L250 150"/><path d="M-10 128 L340 118"/><path d="M290 -10 L300 150"/></g>
  <g stroke-width="1.5" opacity=".35"><path d="M70 -10 L64 150"/><path d="M180 -10 L188 150"/><path d="M-10 62 L340 74"/></g></svg>';
    private const PIN = '<svg class="size-9 drop-shadow-md" viewBox="0 0 24 24" aria-hidden="true"><path fill="var(--c)" d="M12 2.25c-4.14 0-7.5 3.2-7.5 7.32 0 5.3 6.47 11.48 6.75 11.74a1.1 1.1 0 0 0 1.5 0c.28-.26 6.75-6.44 6.75-11.74 0-4.12-3.36-7.32-7.5-7.32Z"/><circle cx="12" cy="9.75" r="2.6" fill="#fff"/></svg>';
    private const ARROW_SM = '<svg class="ml-auto size-4 shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>';

    // Logotipos de redes (simplificados) y su color de marca
    private const BRAND = [
        'instagram' => ['bg-linear-to-br from-[#f58529] via-[#dd2a7b] to-[#8134af]', '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.3" cy="6.7" r="1.3" fill="currentColor"/>'],
        'facebook' => ['bg-[#1877f2]', '<path fill="currentColor" d="M13.5 21v-7.5h2.6l.4-3.1h-3V8.5c0-.9.3-1.5 1.6-1.5h1.6V4.2c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.3H7.9v3.1h2.6V21h3z"/>'],
        'tiktok' => ['bg-zinc-950', '<path fill="currentColor" d="M16.6 3c.3 2.3 1.6 3.7 3.9 3.9v3.2c-1.4.1-2.7-.3-3.9-1.1v6.1c0 3.4-2.4 5.9-5.8 5.9A5.8 5.8 0 0 1 5 15.2c0-3.6 3-6.1 6.6-5.7v3.3c-1.7-.4-3.3.7-3.3 2.4 0 1.4 1.1 2.5 2.5 2.5 1.6 0 2.6-1.1 2.6-2.9V3h3.2z"/>'],
        'linkedin' => ['bg-[#0a66c2]', '<path fill="currentColor" d="M6.9 8.6H3.6V20h3.3V8.6zM5.3 3.2a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 0 0 0-3.8zM20.4 13.4c0-3-1.6-4.9-4.2-4.9-1.9 0-2.8 1-3.2 1.8V8.6H9.7V20H13v-6c0-1.6.3-3.1 2.3-3.1 1.9 0 2 1.8 2 3.2V20h3.3l-.2-6.6z"/>'],
        'x' => ['bg-zinc-950', '<path fill="currentColor" d="M17.7 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.3L5.3 21H2.2l7.3-8.3L2 3h6.4l4.4 5.8L17.7 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11 14.5z"/>'],
        'youtube' => ['bg-[#ff0000]', '<path fill="currentColor" d="M21.6 7.2a2.6 2.6 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.6 2.6 0 0 0 2.4 7.2 27 27 0 0 0 2 12a27 27 0 0 0 .4 4.8 2.6 2.6 0 0 0 1.8 1.8c1.6.4 7.8.4 7.8.4s6.2 0 7.8-.4a2.6 2.6 0 0 0 1.8-1.8A27 27 0 0 0 22 12a27 27 0 0 0-.4-4.8zM10 15V9l5.2 3L10 15z"/>'],
    ];

    private static function brandIcon(string $k, string $cls = 'size-5'): string
    {
        return '<svg class="' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . self::BRAND[$k][1] . '</svg>';
    }

    /** Datos comunes a los tres estilos */
    private static function data(array $c, string $code, string $base, ?string $photoUrl, ?string $coverUrl): array
    {
        $ext = 'target="_blank" rel="noopener"';
        $wa = !empty($c['whatsapp']) ? 'https://wa.me/' . Card::waNumber($c['whatsapp']) : '';
        $actions = array_values(array_filter([
            $wa ? ['href' => $wa, 'ic' => Html::waIcon('size-5'), 'label' => 'WhatsApp', 'ext' => $ext, 'k' => 'wa'] : null,
            !empty($c['phone']) ? ['href' => Card::telLink($c['phone']), 'ic' => self::i('phone'), 'label' => 'Llamar', 'ext' => '', 'k' => 'tel'] : null,
            !empty($c['email']) ? ['href' => 'mailto:' . $c['email'], 'ic' => self::i('mail'), 'label' => 'Correo', 'ext' => '', 'k' => 'mail'] : null,
            (!empty($c['address']) || !empty($c['maps'])) ? ['href' => Card::mapsLink($c), 'ic' => self::i('pin'), 'label' => 'Ubicación', 'ext' => $ext, 'k' => 'map'] : null,
        ]));
        $bank = null;
        if (Card::hasBank($c)) {
            $bank = [
                'name' => $c['bankName'] ?? '', 'holder' => $c['bankHolder'] ?? '', 'note' => $c['bankNote'] ?? '', 'network' => Card::network($c['bankCard'] ?? ''),
                'rows' => array_values(array_filter([
                    !empty($c['bankCard']) ? ['label' => 'Número de tarjeta', 'value' => self::group($c['bankCard']), 'raw' => $c['bankCard'], 'what' => 'Número de tarjeta'] : null,
                    !empty($c['bankClabe']) ? ['label' => 'CLABE interbancaria', 'value' => self::group($c['bankClabe']), 'raw' => $c['bankClabe'], 'what' => 'CLABE'] : null,
                    !empty($c['bankAccount']) ? ['label' => 'Número de cuenta', 'value' => self::group($c['bankAccount']), 'raw' => $c['bankAccount'], 'what' => 'Número de cuenta'] : null,
                ])),
                'card' => !empty($c['bankCard']) ? self::group($c['bankCard']) : '',
            ];
        }
        $socials = [];
        foreach (Card::SOCIALS as [$k, $label]) if (!empty($c[$k])) $socials[] = ['k' => $k, 'label' => $label, 'href' => $c[$k]];
        return [
            'ink' => Html::lum($c['color']) > 0.45 ? '#18181b' : '#ffffff',
            'cardUrl' => "{$base}/r/{$code}",
            'actions' => $actions,
            'contact' => array_values(array_filter([
                !empty($c['phone']) ? ['href' => Card::telLink($c['phone']), 'ic' => self::i('phone'), 'label' => 'Teléfono', 'value' => $c['phone'], 'ext' => '', 'wa' => false] : null,
                $wa ? ['href' => $wa, 'ic' => Html::waIcon('size-5'), 'label' => 'WhatsApp', 'value' => $c['whatsapp'], 'ext' => $ext, 'wa' => true] : null,
                !empty($c['email']) ? ['href' => 'mailto:' . $c['email'], 'ic' => self::i('mail'), 'label' => 'Correo', 'value' => $c['email'], 'ext' => '', 'wa' => false] : null,
                !empty($c['website']) ? ['href' => $c['website'], 'ic' => self::i('globe'), 'label' => 'Sitio web', 'value' => self::hostOf($c['website']), 'ext' => $ext, 'wa' => false] : null,
            ])),
            'location' => (!empty($c['address']) || !empty($c['maps'])) ? ['href' => Card::mapsLink($c), 'text' => ($c['address'] ?? '') ?: 'Ver en el mapa'] : null,
            'hours' => !empty($c['hours']) ? array_values(array_filter(array_map('trim', explode("\n", $c['hours'])), fn ($l) => $l !== '')) : [],
            'socials' => $socials,
            'photoUrl' => $photoUrl, 'coverUrl' => $coverUrl, 'ext' => $ext, 'bank' => $bank,
            'subtitle' => implode(' · ', array_filter([$c['person'] ?? '', $c['title'] ?? ''])),
        ];
    }

    private static function avatar(array $c, array $d, string $cls, string $initialsCls): string
    {
        return $d['photoUrl']
            ? '<img src="' . self::e($d['photoUrl']) . '" alt="' . self::e($c['name']) . '" class="' . $cls . ' object-cover">'
            : '<div class="' . $cls . ' ' . $initialsCls . ' grid place-items-center font-bold">' . self::e(Html::initials($c['name'])) . '</div>';
    }

    private static function shareBtn(array $d, array $c, string $cls): string
    {
        return '<button type="button" data-share data-url="' . self::e($d['cardUrl']) . '" data-title="' . self::e($c['name']) . '" class="' . $cls . '" aria-label="Compartir tarjeta">' . self::i('share') . '</button>';
    }

    private static function saveBar(string $code, string $wrapCls, string $btnCls): string
    {
        return '<div class="' . $wrapCls . '"><a href="/v/' . self::e($code) . '.vcf" class="' . $btnCls . '">' . self::i('add') . 'Guardar contacto</a></div>';
    }

    private static function footer(string $cls): string
    {
        return '<footer class="' . $cls . '"><a href="https://skyzotecnology.online/" target="_blank" rel="noopener" class="transition hover:opacity-80">Tarjeta digital hecha con <b>Skyzo</b></a></footer>';
    }

    private static function copyBtn(array $r, string $cls): string
    {
        return '<button type="button" data-copy="' . self::e($r['raw']) . '" data-what="' . self::e($r['what']) . '" class="' . $cls . '">' . self::i('copy', 'size-4') . '<span>Copiar</span></button>';
    }

    /** Tarjeta bancaria dibujada (solo si hay número de tarjeta) */
    private static function bankCardVisual(array $b, string $variant): string
    {
        if (!$b['card']) return '';
        $bg = $variant === 'metal'
            ? 'background:linear-gradient(135deg,#2a2a2e 0%,#111114 45%,#1d1d21 100%)'
            : 'background:linear-gradient(135deg,color-mix(in oklab,var(--c) 78%,#0b0b0f) 0%,color-mix(in oklab,var(--c) 40%,#0b0b0f) 100%)';
        return '<div class="relative flex aspect-[1.586/1] w-full flex-col justify-between gap-2.5 rounded-[1.1rem] p-4 text-white shadow-xl shadow-black/25 ring-1 ring-white/10 sm:p-5" style="' . $bg . '">
    <div class="pointer-events-none absolute inset-0 overflow-hidden rounded-[1.1rem]" aria-hidden="true">
      <div class="absolute -top-16 -right-10 size-56 rounded-full bg-white/10 blur-2xl"></div>
      <div class="absolute -bottom-24 -left-16 size-64 rounded-full ' . ($variant === 'metal' ? 'bg-(--c)/25' : 'bg-black/20') . ' blur-2xl"></div>
      <div class="absolute inset-0 opacity-30 mix-blend-overlay" style="background-image:' . Html::grain() . '"></div>
    </div>
      <div class="relative flex items-start justify-between gap-3"><span class="truncate text-[15px] font-semibold tracking-wide">' . self::e($b['name'] ?: 'Tarjeta') . '</span>
        ' . ($b['network'] ? '<span class="shrink-0 text-lg font-extrabold tracking-tight italic opacity-90">' . $b['network'] . '</span>' : '') . '</div>
      <div class="relative flex items-center gap-3">
        <svg class="h-8 w-11" viewBox="0 0 44 32" aria-hidden="true"><rect width="44" height="32" rx="6" fill="#e9c46a"/><rect width="44" height="32" rx="6" fill="url(#chipShine)"/><path d="M0 11h14m16 0h14M0 21h14m16 0h14M14 0v32M30 0v32M14 11h16v10H14z" stroke="#b08b2e" stroke-width="1.3" fill="none"/>
          <defs><linearGradient id="chipShine" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".45"/><stop offset=".6" stop-color="#fff" stop-opacity="0"/></linearGradient></defs></svg>
        <svg class="size-6 rotate-90 opacity-80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M8.5 16.5a6 6 0 0 1 7 0M6 13.5a10 10 0 0 1 12 0M3.5 10.5a14 14 0 0 1 17 0"/></svg>
      </div>
      <p class="relative font-mono text-[1.05rem] tracking-[.12em] whitespace-nowrap min-[380px]:text-[1.15rem] min-[380px]:tracking-[.14em] sm:text-xl [text-shadow:0_1px_1px_rgb(0_0_0/.35)]">' . self::e($b['card']) . '</p>
      <div class="relative min-w-0"><p class="text-[9px] tracking-[.2em] uppercase opacity-60">Titular</p><p class="line-clamp-2 text-sm leading-snug font-medium tracking-wide break-words uppercase">' . self::e($b['holder'] ?: '—') . '</p></div>
    </div>';
    }

    /** Bloque «Tarjeta»: datos para transferir, con botón de copiar en cada número */
    private static function bankBlock(array $b, array $o): string
    {
        $rows = '';
        foreach ($b['rows'] as $r) $rows .= '<li class="' . $o['rowCls'] . '"><div class="min-w-0 flex-1"><p class="' . $o['labelCls'] . '">' . $r['label'] . '</p><p class="' . $o['valueCls'] . '">' . self::e($r['value']) . '</p></div>' . self::copyBtn($r, $o['btnCls']) . '</li>';
        if (!$b['card'] && ($b['name'] || $b['holder'])) {
            $rows .= '<li class="' . $o['rowCls'] . '"><div class="min-w-0 flex-1"><p class="' . $o['labelCls'] . '">' . self::e($b['name'] ? 'Banco' : 'Titular') . '</p><p class="' . $o['valueCls'] . ' font-sans! tracking-normal!">' . self::e(implode(' · ', array_filter([$b['name'], $b['holder']]))) . '</p></div></li>';
        }
        return self::bankCardVisual($b, $o['variant'] ?? 'color') . '
    <ul class="' . ($b['card'] ? 'mt-3' : '') . ' ' . $o['divider'] . '">' . $rows . '</ul>
    ' . ($b['note'] ? '<p class="' . $o['noteCls'] . '">' . self::e($b['note']) . '</p>' : '');
    }

    private static function socialsList(array $d, string $aCls, string $iconWrap, string $iconSize, string $labelCls): string
    {
        $h = '';
        foreach ($d['socials'] as $s) {
            $h .= '<a href="' . self::e($s['href']) . '" ' . $d['ext'] . ' class="' . str_replace('{brand}', self::BRAND[$s['k']][0], $aCls) . '"><span class="' . str_replace('{brand}', self::BRAND[$s['k']][0], $iconWrap) . '">' . self::brandIcon($s['k'], $iconSize) . '</span><span class="' . $labelCls . '">' . $s['label'] . '</span>' . self::ARROW_SM . '</a>';
        }
        return $h;
    }

    // ---------- Estilo «Moderno» ----------
    private static function moderno(array $c, string $code, array $d): string
    {
        $tile = 'rounded-[1.6rem] bg-zinc-50 ring-1 ring-zinc-200/80 dark:bg-zinc-800/50 dark:ring-zinc-700/60';
        $head = fn ($t, $ic = '') => '<p class="mb-3 flex items-center gap-2 text-[11px] font-semibold tracking-[.14em] text-zinc-500 uppercase dark:text-zinc-400">' . ($ic ? '<span class="text-(--ct)">' . $ic . '</span>' : '') . $t . '</p>';
        $main = $d['actions'][0] ?? null;
        $rest = array_slice($d['actions'], 1);
        $tiles = '';
        $nc = count($d['contact']);
        foreach ($d['contact'] as $i => $r) {
            $tiles .= '<a href="' . self::e($r['href']) . '" ' . $r['ext'] . ' class="' . $tile . ' group flex min-w-0 flex-col gap-3 p-4 transition hover:-translate-y-0.5 hover:shadow-md ' . ($nc % 2 && $i === $nc - 1 ? 'col-span-2' : '') . '">
      <span class="grid size-10 place-items-center rounded-2xl ' . ($r['wa'] ? 'bg-[#25d366] text-white' : 'bg-(--c) text-(--ink)') . '">' . $r['ic'] . '</span>
      <span class="min-w-0"><span class="block text-xs text-zinc-500 dark:text-zinc-400">' . $r['label'] . '</span><span class="block truncate text-[15px] font-semibold">' . self::e($r['value']) . '</span></span></a>';
        }
        $nav = '';
        if ($main) {
            $nav = '<nav class="mt-6 flex gap-2 px-5 lg:px-0" aria-label="Acciones">
    <a href="' . self::e($main['href']) . '" ' . $main['ext'] . ' class="flex h-13 min-w-0 flex-1 items-center justify-center gap-2 rounded-2xl ' . ($main['k'] === 'wa' ? 'bg-[#25d366] text-white' : 'bg-(--c) text-(--ink)') . ' px-4 font-semibold shadow-lg shadow-zinc-900/10 transition active:scale-[.98]">' . $main['ic'] . ($main['k'] === 'tel' ? 'Llamar ahora' : $main['label']) . '</a>
    ' . implode('', array_map(fn ($a) => '<a href="' . self::e($a['href']) . '" ' . $a['ext'] . ' aria-label="' . $a['label'] . '" title="' . $a['label'] . '" class="grid size-13 shrink-0 place-items-center rounded-2xl bg-zinc-100 text-zinc-700 transition hover:bg-zinc-200 active:scale-95 dark:bg-zinc-800 dark:text-zinc-200">' . $a['ic'] . '</a>', $rest)) . '
  </nav>';
        }
        $loc = $d['location'] ? '<a href="' . self::e($d['location']['href']) . '" ' . $d['ext'] . ' class="' . $tile . ' group relative col-span-2 overflow-hidden">
      <div class="relative h-28 overflow-hidden bg-(--c)/10 text-(--c)">' . self::STREETS . '<span class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-[70%] transition group-hover:-translate-y-[85%]">' . self::PIN . '</span></div>
      <div class="flex items-center gap-3 p-4"><div class="min-w-0 flex-1"><p class="text-xs text-zinc-500 dark:text-zinc-400">Ubicación</p><p class="text-[15px] leading-snug font-semibold">' . self::e($d['location']['text']) . '</p></div>
        <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-(--c) px-3 py-1.5 text-xs font-semibold text-(--ink)">Cómo llegar ' . self::i('arrow', 'size-3.5') . '</span></div></a>' : '';
        $hours = $d['hours'] ? '<div class="' . $tile . ' col-span-2 p-5">' . $head('Horario', self::i('clock', 'size-4')) . '<ul class="space-y-1.5 text-[15px]">' . implode('', array_map(fn ($h) => '<li>' . self::e($h) . '</li>', $d['hours'])) . '</ul></div>' : '';
        $socials = $d['socials'] ? '<div class="' . $tile . ' col-span-2 p-5">' . $head('Sígueme en redes') . '<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">'
            . self::socialsList($d, 'flex min-w-0 items-center gap-3 rounded-2xl px-3.5 py-3.5 font-semibold text-white shadow-md transition hover:-translate-y-0.5 hover:shadow-lg active:scale-[.98] {brand}', 'grid size-9 shrink-0 place-items-center rounded-xl bg-white/20', 'size-[22px]', 'min-w-0 truncate text-[15px]') . '</div></div>' : '';
        $bank = $d['bank'] ? '<section class="' . $tile . ' col-span-2 p-4">' . $head('Tarjeta · datos para transferir', self::i('bank', 'size-4')) . '
      ' . self::bankBlock($d['bank'], ['rowCls' => 'flex items-center gap-3 py-3', 'labelCls' => 'text-xs text-zinc-500 dark:text-zinc-400', 'valueCls' => 'font-mono text-[15px] font-medium tracking-wide break-words',
            'btnCls' => 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 shadow-xs ring-1 ring-zinc-200 transition active:scale-95 dark:bg-zinc-900 dark:text-zinc-200 dark:ring-zinc-700',
            'noteCls' => 'mt-2 rounded-xl bg-white px-3 py-2.5 text-sm text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700', 'divider' => 'divide-y divide-zinc-200 dark:divide-zinc-700']) . '</section>' : '';
        $cover = $d['coverUrl'] ? '<img src="' . self::e($d['coverUrl']) . '" alt="" class="absolute inset-0 size-full object-cover"><div class="absolute inset-0 bg-linear-to-t from-black/45 via-black/5 to-black/20"></div>'
            : '<div class="absolute inset-0 bg-(--c)" style="background-image:radial-gradient(at 15% 15%,color-mix(in oklab,var(--c) 55%,#fff) 0,transparent 55%),radial-gradient(at 85% 10%,color-mix(in oklab,var(--c) 60%,#000) 0,transparent 50%),radial-gradient(at 70% 95%,color-mix(in oklab,var(--c) 70%,#fff) 0,transparent 50%)"></div>
         <div class="absolute inset-0 opacity-40 mix-blend-overlay" style="background-image:' . Html::grain() . '"></div>';
        return '<body class="min-h-dvh bg-zinc-100 text-zinc-900 dark:bg-black dark:text-zinc-100" style="--c:' . self::e($c['color']) . ';--ink:' . $d['ink'] . ';--ct:color-mix(in oklab,var(--c) 78%,#000)">
<main class="relative mx-auto min-h-dvh w-full max-w-md overflow-x-clip bg-white sm:my-8 sm:min-h-0 sm:rounded-[2.5rem] sm:shadow-2xl sm:ring-1 sm:ring-zinc-900/5 lg:max-w-5xl dark:bg-zinc-900">
  <header class="relative h-60 overflow-hidden sm:rounded-t-[2.5rem] lg:h-72">
    ' . $cover . '
    ' . self::shareBtn($d, $c, 'absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-black/25 text-white ring-1 ring-white/25 backdrop-blur-md transition hover:bg-black/40') . '
  </header>
  <div class="lg:grid lg:grid-cols-2 lg:items-start lg:gap-10 lg:px-10"><div class="min-w-0">
  <section class="relative -mt-16 px-6 lg:px-0">
    ' . self::avatar($c, $d, 'size-28 rounded-[1.9rem] bg-white shadow-xl ring-[5px] ring-white dark:ring-zinc-900', 'bg-(--c)! text-4xl text-(--ink)') . '
    <h1 class="mt-4 text-[2.1rem] leading-[1.02] font-black tracking-[-.035em] text-balance">' . self::e($c['name']) . '</h1>
    ' . ($d['subtitle'] ? '<p class="mt-2 text-[15px] font-semibold text-(--ct) dark:text-(--c)">' . self::e($d['subtitle']) . '</p>' : '') . '
    ' . (!empty($c['tagline']) ? '<p class="mt-3 text-[15px] leading-relaxed text-pretty whitespace-pre-line text-zinc-500 dark:text-zinc-400">' . self::e($c['tagline']) . '</p>' : '') . '
  </section>
  ' . $nav . '
  <div class="mt-6 grid grid-cols-2 gap-3 px-5 lg:px-0">
    ' . $tiles . '
  </div></div>
  <div class="mt-3 grid grid-cols-2 content-start gap-3 px-5 lg:mt-10 lg:px-0">
    ' . $loc . '
    ' . $hours . '
    ' . $socials . '
    ' . $bank . '
  </div></div>
  ' . self::footer('px-6 pt-8 pb-4 text-center text-xs text-zinc-400') . '
  ' . self::saveBar($code, 'sticky bottom-0 z-10 bg-linear-to-t from-white via-white/95 to-white/0 px-5 pt-6 pb-[max(1rem,env(safe-area-inset-bottom))] sm:rounded-b-[2.5rem] dark:from-zinc-900 dark:via-zinc-900/95 dark:to-zinc-900/0 lg:static lg:mx-auto lg:max-w-sm lg:bg-none lg:pb-10',
            'flex w-full items-center justify-center gap-2 rounded-2xl bg-zinc-900 py-4 text-base font-semibold text-white shadow-xl shadow-zinc-900/20 transition active:scale-[.98] dark:bg-white dark:text-zinc-900') . '
</main>';
    }

    // ---------- Estilo «Elegante» ----------
    private static function elegante(array $c, string $code, array $d): string
    {
        $label = fn ($t) => '<h2 class="mb-4 flex items-center gap-3 text-[10px] font-semibold tracking-[.32em] text-zinc-500 uppercase"><span class="h-px w-6 bg-(--cl)"></span>' . $t . '</h2>';
        $cover = $d['coverUrl'] ? '<img src="' . self::e($d['coverUrl']) . '" alt="" class="absolute inset-0 size-full object-cover opacity-80">'
            : '<div class="absolute -top-28 left-1/2 size-[28rem] -translate-x-1/2 rounded-full bg-(--c)/40 blur-3xl"></div>
         <svg class="absolute inset-0 size-full text-white/[.06]" aria-hidden="true"><defs><pattern id="lines" width="22" height="22" patternUnits="userSpaceOnUse" patternTransform="rotate(35)"><path d="M0 0v22" stroke="currentColor" stroke-width="1"/></pattern></defs><rect width="100%" height="100%" fill="url(#lines)"/></svg>';
        $actions = $d['actions'] ? '<nav class="mt-9 flex justify-center gap-5 px-6" aria-label="Acciones">' . implode('', array_map(fn ($a) => '<a href="' . self::e($a['href']) . '" ' . $a['ext'] . ' class="group flex w-16 flex-col items-center gap-2 text-[11px] tracking-wide text-zinc-400">
      <span class="grid size-14 place-items-center rounded-full text-(--cl) ring-1 ring-white/15 transition group-hover:bg-(--c) group-hover:text-(--ink) group-hover:ring-(--c)">' . $a['ic'] . '</span>' . $a['label'] . '</a>', $d['actions'])) . '</nav>' : '';
        $contact = $d['contact'] ? '<section>' . $label('Contacto') . '<ul class="divide-y divide-white/[.08] border-y border-white/[.08]">' . implode('', array_map(fn ($r) => '<li><a href="' . self::e($r['href']) . '" ' . $r['ext'] . ' class="flex items-center gap-4 py-4 transition hover:opacity-80">
        <span class="text-(--cl)">' . $r['ic'] . '</span><span class="min-w-0 flex-1"><span class="block text-[10px] tracking-[.2em] text-zinc-500 uppercase">' . $r['label'] . '</span><span class="block truncate text-[15px] text-zinc-100">' . self::e($r['value']) . '</span></span>' . self::CHEVRON . '</a></li>', $d['contact'])) . '</ul></section>' : '';
        $loc = $d['location'] ? '<section>' . $label('Dirección') . '<a href="' . self::e($d['location']['href']) . '" ' . $d['ext'] . ' class="group flex items-center gap-4"><p class="flex-1 font-display text-xl leading-snug font-[350] text-zinc-100">' . self::e($d['location']['text']) . '</p>
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-(--c) text-(--ink) transition group-hover:scale-105">' . self::i('arrow', 'size-5') . '</span></a></section>' : '';
        $hours = $d['hours'] ? '<section>' . $label('Horario') . '<ul class="space-y-2 text-[15px] text-zinc-300">' . implode('', array_map(fn ($h) => '<li class="flex gap-3"><span class="mt-2.5 h-px w-3 shrink-0 bg-(--cl)"></span>' . self::e($h) . '</li>', $d['hours'])) . '</ul></section>' : '';
        $socials = $d['socials'] ? '<section>' . $label('Sígueme en redes') . '<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">'
            . self::socialsList($d, 'group flex min-w-0 items-center gap-3 rounded-2xl bg-white/[.06] px-3.5 py-3.5 font-semibold text-white ring-1 ring-white/20 transition hover:bg-white hover:text-black active:scale-[.98]', 'grid size-9 shrink-0 place-items-center rounded-xl text-white {brand}', 'size-[22px]', 'min-w-0 truncate text-[15px]') . '</div></section>' : '';
        $bank = $d['bank'] ? '<section>' . $label('Tarjeta · para transferir') . '
      ' . self::bankBlock($d['bank'], ['variant' => 'metal', 'rowCls' => 'flex items-center gap-3 py-4', 'labelCls' => 'text-[10px] tracking-[.2em] text-zinc-500 uppercase', 'valueCls' => 'mt-0.5 font-mono text-[15px] tracking-wider break-words text-zinc-100',
            'btnCls' => 'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium text-(--cl) ring-1 ring-white/15 transition hover:bg-white/10 active:scale-95',
            'noteCls' => 'mt-3 text-sm leading-relaxed text-zinc-400', 'divider' => 'divide-y divide-white/[.08] border-b border-white/[.08]']) . '</section>' : '';
        return '<body class="min-h-dvh bg-black text-zinc-100" style="--c:' . self::e($c['color']) . ';--ink:' . $d['ink'] . ';--cl:color-mix(in oklab,var(--c) 70%,#fff)">
<main class="relative mx-auto min-h-dvh w-full max-w-md overflow-x-clip bg-[#0a0a0c] sm:my-8 sm:min-h-0 sm:rounded-[2.5rem] sm:ring-1 sm:ring-white/10 lg:max-w-5xl">
  <header class="relative h-72 overflow-hidden sm:rounded-t-[2.5rem] lg:h-80">
    ' . $cover . '
    <div class="absolute inset-0 bg-linear-to-b from-black/40 via-[#0a0a0c]/30 to-[#0a0a0c]"></div>
    <div class="relative flex items-center justify-between px-6 pt-6">
      <p class="text-[10px] font-semibold tracking-[.35em] text-white/60 uppercase">Tarjeta de presentación</p>
      ' . self::shareBtn($d, $c, 'grid size-10 place-items-center rounded-full text-white/80 ring-1 ring-white/20 backdrop-blur transition hover:bg-white/10') . '
    </div>
  </header>
  <section class="relative -mt-28 px-7 text-center">
    ' . self::avatar($c, $d, 'mx-auto size-28 rounded-full bg-zinc-900 ring-1 ring-(--cl)/60 ring-offset-[5px] ring-offset-[#0a0a0c]', 'bg-(--c)! text-3xl text-(--ink) font-display!') . '
    <h1 class="mt-7 font-display text-[2.6rem] leading-[1.02] font-[380] tracking-[-.02em] text-balance text-white">' . self::e($c['name']) . '</h1>
    ' . ($d['subtitle'] ? '<p class="mt-3 text-[11px] font-semibold tracking-[.28em] text-(--cl) uppercase">' . self::e($d['subtitle']) . '</p>' : '') . '
    <div class="my-7 flex items-center justify-center gap-3" aria-hidden="true"><span class="h-px w-16 bg-linear-to-r from-transparent to-white/25"></span><span class="size-1.5 rotate-45 bg-(--cl)"></span><span class="h-px w-16 bg-linear-to-l from-transparent to-white/25"></span></div>
    ' . (!empty($c['tagline']) ? '<p class="mx-auto max-w-sm font-display text-[17px] leading-relaxed font-[350] text-pretty whitespace-pre-line text-zinc-300">' . self::e($c['tagline']) . '</p>' : '') . '
  </section>
  ' . $actions . '
  <div class="space-y-10 px-7 pt-12 lg:grid lg:grid-cols-2 lg:gap-x-16 lg:gap-y-12 lg:space-y-0 lg:px-16 lg:pt-16">
    ' . $contact . '
    ' . $loc . '
    ' . $hours . '
    ' . $socials . '
    ' . $bank . '
  </div>
  ' . self::footer('px-6 pt-12 pb-4 text-center text-xs text-zinc-600') . '
  ' . self::saveBar($code, 'sticky bottom-0 z-10 bg-linear-to-t from-[#0a0a0c] via-[#0a0a0c]/95 to-transparent px-6 pt-6 pb-[max(1rem,env(safe-area-inset-bottom))] sm:rounded-b-[2.5rem] lg:static lg:mx-auto lg:max-w-sm lg:bg-none lg:pb-10',
            'flex w-full items-center justify-center gap-2 rounded-full bg-(--c) py-4 text-base font-semibold text-(--ink) shadow-lg shadow-black/50 transition active:scale-[.98]') . '
</main>';
    }

    // ---------- Estilo «Clásica» ----------
    private static function clasica(array $c, string $code, array $d): string
    {
        $rows = $d['contact'];
        if ($d['location']) $rows[] = ['href' => $d['location']['href'], 'ic' => self::i('pin'), 'label' => 'Dirección', 'value' => $d['location']['text'], 'ext' => $d['ext']];
        $h2 = fn ($t) => '<h2 class="mb-3 font-display text-[1.35rem] font-semibold tracking-tight text-stone-900">' . $t . '</h2>';
        $grain = Html::grain();
        $cover = $d['coverUrl'] ? '<img src="' . self::e($d['coverUrl']) . '" alt="" class="absolute inset-y-0 right-0 h-full w-[55%] object-cover [mask-image:linear-gradient(to_right,transparent,#000_45%)]">'
            : '<div class="absolute inset-y-0 right-0 w-[38%] bg-(--c)"><div class="absolute inset-0 opacity-30 mix-blend-overlay" style="background-image:' . $grain . '"></div></div>';
        $na = count($d['actions']);
        $actions = $na ? '<nav class="mt-6 grid gap-2" style="grid-template-columns:repeat(' . min($na, 4) . ',minmax(0,1fr))" aria-label="Acciones">' . implode('', array_map(fn ($a) => '<a href="' . self::e($a['href']) . '" ' . $a['ext'] . ' class="flex flex-col items-center gap-1.5 rounded-2xl bg-[#fffdf8] py-3.5 text-xs font-medium text-stone-600 shadow-xs ring-1 ring-stone-300/60 transition hover:ring-(--c) active:scale-[.97]"><span class="text-(--ct)">' . $a['ic'] . '</span>' . $a['label'] . '</a>', $d['actions'])) . '</nav>' : '';
        $contact = $rows ? '<section class="mt-9">' . $h2('Datos de contacto') . '<ul class="divide-y divide-dashed divide-stone-300 border-y border-dashed border-stone-300">
    ' . implode('', array_map(fn ($r) => '<li><a href="' . self::e($r['href']) . '" ' . $r['ext'] . ' class="flex items-center gap-3.5 py-3.5 transition hover:opacity-75">
      <span class="text-(--ct)">' . $r['ic'] . '</span><span class="min-w-0 flex-1"><span class="block text-xs text-stone-500">' . $r['label'] . '</span><span class="block truncate font-medium text-stone-900">' . self::e($r['value']) . '</span></span>' . self::CHEVRON . '</a></li>', $rows)) . '</ul></section>' : '';
        $hours = $d['hours'] ? '<section class="mt-9">' . $h2('Horario') . '<ul class="space-y-1.5 text-[15px] text-stone-700">' . implode('', array_map(fn ($h) => '<li class="flex gap-3"><span class="text-(--ct)">·</span>' . self::e($h) . '</li>', $d['hours'])) . '</ul></section>' : '';
        $socials = $d['socials'] ? '<section class="mt-9">' . $h2('Sígueme en redes') . '<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">'
            . self::socialsList($d, 'flex min-w-0 items-center gap-3 rounded-xl px-3.5 py-3 font-semibold text-white shadow-md transition hover:-translate-y-0.5 active:scale-[.98] {brand}', 'grid size-8 shrink-0 place-items-center rounded-lg bg-white/20', 'size-5', 'min-w-0 truncate') . '</div></section>' : '';
        $bank = $d['bank'] ? '<section class="mt-9">' . $h2('Tarjeta para transferir') . '
    ' . self::bankBlock($d['bank'], ['rowCls' => 'flex items-center gap-3 py-3.5', 'labelCls' => 'text-xs text-stone-500', 'valueCls' => 'font-mono text-[15px] tracking-wide break-words text-stone-900',
            'btnCls' => 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#fffdf8] px-3 py-1.5 text-xs font-semibold text-stone-700 shadow-xs ring-1 ring-stone-300 transition active:scale-95',
            'noteCls' => 'mt-3 rounded-xl bg-[#fffdf8] px-3.5 py-2.5 text-sm text-stone-600 ring-1 ring-stone-300/70', 'divider' => 'divide-y divide-dashed divide-stone-300 border-b border-dashed border-stone-300']) . '</section>' : '';
        return '<body class="min-h-dvh text-stone-800" style="background-color:#f3eee4;--c:' . self::e($c['color']) . ';--ink:' . $d['ink'] . ';--ct:color-mix(in oklab,var(--c) 78%,#000)">
<div class="pointer-events-none fixed inset-0 opacity-[.13] mix-blend-multiply" style="background-image:' . $grain . '" aria-hidden="true"></div>
<main class="relative mx-auto min-h-dvh w-full max-w-md overflow-x-clip px-5 pt-5 sm:my-8 sm:min-h-0 lg:max-w-5xl lg:px-10 lg:pt-10">
  <div class="flex items-center justify-between"><p class="font-display text-sm font-medium tracking-wide text-stone-500 italic">Tarjeta de presentación</p>
    ' . self::shareBtn($d, $c, 'grid size-10 place-items-center rounded-full bg-white/70 text-stone-600 shadow-sm ring-1 ring-stone-300/70 backdrop-blur transition hover:text-stone-900') . '</div>
  <div class="lg:grid lg:grid-cols-2 lg:items-start lg:gap-14"><div class="lg:sticky lg:top-10">
  <div class="relative mt-5 [perspective:1200px]">
    <div class="relative aspect-[1.75/1] -rotate-[1.5deg] overflow-hidden rounded-[1.1rem] bg-[#fffdf8] shadow-[0_18px_40px_-12px_rgb(68_50_20/.35),0_2px_6px_rgb(68_50_20/.12)] ring-1 ring-stone-900/5">
      ' . $cover . '
      <div class="absolute top-0 left-0 h-full w-1.5 bg-(--c)"></div>
      <div class="relative flex h-full w-[62%] flex-col justify-between p-5 pl-6">
        ' . self::avatar($c, $d, 'size-12 rounded-xl bg-stone-100 ring-1 ring-stone-200', 'bg-(--c)! text-lg text-(--ink)') . '
        <div class="min-w-0"><h1 class="font-display text-[1.45rem] leading-[1.05] font-semibold tracking-tight text-stone-900">' . self::e($c['name']) . '</h1>
          ' . ($d['subtitle'] ? '<p class="mt-1 truncate text-xs font-medium text-stone-500">' . self::e($d['subtitle']) . '</p>' : '') . '</div>
      </div>
    </div>
  </div>
  ' . (!empty($c['tagline']) ? '<p class="mt-8 px-1 font-display text-[1.15rem] leading-relaxed font-[380] text-pretty whitespace-pre-line text-stone-700">«' . self::e($c['tagline']) . '»</p>' : '') . '
  ' . $actions . '
  </div><div class="min-w-0 lg:pt-5 lg:[&>section:first-child]:mt-0">
  ' . $contact . '
  ' . $hours . '
  ' . $socials . '
  ' . $bank . '
  </div></div>
  ' . self::footer('pt-10 pb-4 text-center text-xs text-stone-400') . '
  ' . self::saveBar($code, 'sticky bottom-0 z-10 -mx-5 px-5 pt-6 pb-[max(1rem,env(safe-area-inset-bottom))] lg:static lg:mx-auto lg:max-w-sm lg:pb-10" style="background:linear-gradient(to top,#f3eee4 55%,rgb(243 238 228/0))',
            'flex w-full items-center justify-center gap-2 rounded-2xl bg-stone-900 py-4 text-base font-semibold text-[#fffdf8] shadow-lg shadow-stone-900/25 transition active:scale-[.98]') . '
</main>';
    }

    public static function render(array $c, string $code, string $base, ?string $photoUrl, ?string $coverUrl): string
    {
        $c += ['color' => '#4f46e5', 'name' => ''];
        $d = self::data($c, $code, $base, $photoUrl, $coverUrl);
        $style = in_array($c['style'] ?? '', self::STYLES, true) ? $c['style'] : 'moderno';
        $body = $style === 'elegante' ? self::elegante($c, $code, $d) : ($style === 'clasica' ? self::clasica($c, $code, $d) : self::moderno($c, $code, $d));
        $title = implode(' · ', array_filter([$c['name'], $c['person'] ?? '']));
        $desc = ($c['tagline'] ?? '') ?: (implode(' · ', array_filter([$c['title'] ?? '', $c['address'] ?? ''])) ?: 'Tarjeta de presentación digital');
        $og = $coverUrl ?: $photoUrl;
        return '<!doctype html><html lang="es"><head>' . Html::head() . '
<link rel="preload" href="/fonts/fraunces-latin.woff2" as="font" type="font/woff2" crossorigin>
<title>' . self::e($title) . '</title>
<meta name="description" content="' . self::e($desc) . '">
<meta property="og:title" content="' . self::e($title) . '"><meta property="og:description" content="' . self::e($desc) . '"><meta property="og:type" content="profile">
' . ($og ? '<meta property="og:image" content="' . self::e($base . $og) . '">' : '') . '<meta name="theme-color" content="' . ($style === 'elegante' ? '#0a0a0c' : ($style === 'clasica' ? '#f3eee4' : self::e($c['color']))) . '">
</head>
' . $body . '
<p data-toast hidden role="status" class="fixed bottom-24 left-1/2 z-20 -translate-x-1/2 rounded-full bg-zinc-900 px-4 py-2 text-sm whitespace-nowrap text-white shadow-lg"></p>
<script>
(function () {
  var toast = document.querySelector(\'[data-toast]\'), tt;
  function say(msg) { toast.textContent = msg; toast.hidden = false; clearTimeout(tt); tt = setTimeout(function () { toast.hidden = true; }, 2200); }
  async function copy(text) {
    try { await navigator.clipboard.writeText(text); return true; }
    catch (e) { var t = document.createElement(\'textarea\'); t.value = text; t.setAttribute(\'readonly\', \'\'); t.style.position = \'fixed\'; t.style.opacity = \'0\'; document.body.appendChild(t); t.select(); var ok = false; try { ok = document.execCommand(\'copy\'); } catch (x) {} t.remove(); return ok; }
  }
  var share = document.querySelector(\'[data-share]\');
  share.addEventListener(\'click\', async function () {
    var data = { title: share.dataset.title, url: share.dataset.url };
    try { if (navigator.share) { await navigator.share(data); return; } } catch (e) { if (e && e.name === \'AbortError\') return; }
    if (await copy(share.dataset.url)) say(\'Enlace copiado\');
  });
  document.querySelectorAll(\'[data-copy]\').forEach(function (b) {
    b.addEventListener(\'click\', async function () {
      if (!(await copy(b.dataset.copy))) return say(\'No se pudo copiar\');
      var label = b.querySelector(\'span\'), old = label.textContent;
      label.textContent = \'Copiado\'; say(\'Copiado: \' + b.dataset.what); setTimeout(function () { label.textContent = old; }, 1800);
    });
  });
})();
</script>
</body></html>';
    }
}
