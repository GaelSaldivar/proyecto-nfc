<?php

namespace App\Views;

use App\Support\Card;
use App\Support\Menu;
use App\Support\MenuChat;
use App\Support\Util;

/** Página pública del menú digital o catálogo: estilos «Moderno» (fotos grandes) y «Carta» (letra elegante). */
class MenuPage
{
    private static function e($s): string { return Util::esc($s); }

    private const CLOCK = '<svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>';
    private const SEARCH = '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>';
    private const CLOSE = '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>';
    private const PLATE = '<svg class="size-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8.25v-1.5m0 1.5c-1.355 0-2.697.056-4.024.166C6.845 8.51 6 9.473 6 10.608v2.513m6-4.871c1.355 0 2.697.056 4.024.166C17.155 8.51 18 9.473 18 10.608v2.513M15 8.25v-1.5m-6 1.5v-1.5m12 9.75-1.5.75a3.354 3.354 0 0 1-3 0 3.354 3.354 0 0 0-3 0 3.354 3.354 0 0 1-3 0 3.354 3.354 0 0 0-3 0 3.354 3.354 0 0 1-3 0L3 16.5m15-3.379a48.474 48.474 0 0 0-6-.371c-2.032 0-4.034.126-6 .371m12 0c.39.049.777.102 1.163.16 1.07.16 1.837 1.094 1.837 2.175v5.169c0 .621-.504 1.125-1.125 1.125H4.125A1.125 1.125 0 0 1 3 20.625v-5.17c0-1.08.768-2.014 1.837-2.174A47.78 47.78 0 0 1 6 13.12M12.265 3.11a.375.375 0 1 1-.53 0L12 2.845l.265.265Zm-3 0a.375.375 0 1 1-.53 0L9 2.845l.265.265Zm6 0a.375.375 0 1 1-.53 0L15 2.845l.265.265Z"/></svg>';
    private const BAG = '<svg class="size-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>';
    private const CHEVRON_DOWN = '<svg class="size-4 shrink-0 text-(--mu) transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>';

    // Colores de cada fondo. --ca es el color de marca ajustado para leerse como texto.
    private const THEMES = [
        'claro' => '--bg:#f6f2ea;--sf:#fffdf9;--sf2:#efe8dc;--tx:#1f1a14;--mu:#7b7062;--ln:#e3dacb;--ca:color-mix(in oklab,var(--c) 80%,#000)',
        'oscuro' => '--bg:#0f0e0c;--sf:#1a1815;--sf2:#25221e;--tx:#f6f1e8;--mu:#a69b8c;--ln:#2f2b26;--ca:color-mix(in oklab,var(--c) 62%,#fff)',
    ];
    private const MODERNO = [
        'claro' => '--bg:#ffffff;--sf:#ffffff;--sf2:#f3f3f5;--tx:#111113;--mu:#6b6b74;--ln:#ececf0;--ca:color-mix(in oklab,var(--c) 85%,#000)',
        'oscuro' => '--bg:#0d0d0f;--sf:#17171a;--sf2:#222226;--tx:#f7f7f8;--mu:#a0a0aa;--ln:#26262b;--ca:color-mix(in oklab,var(--c) 60%,#fff)',
    ];

    private static function norm(string $s): string { return mb_strtolower(Util::stripAccents($s)); }

    /** Promociones de hoy (arriba del menú) */
    private static function promosHtml(array $m, string $code, string $cur, array $t, string $titleCls, array $W): string
    {
        $list = array_filter($m['promos'] ?? [], fn ($p) => empty($p['days']) || in_array($t['day'], $p['days'], true));
        if (!$list) return '';
        $h = '<section class="space-y-3 px-4 pt-6 sm:px-8 lg:grid lg:grid-cols-2 lg:gap-4 lg:space-y-0" aria-label="Promociones">';
        foreach ($list as $p) {
            $h .= '<article class="relative overflow-hidden rounded-[1.5rem] bg-(--c) text-(--ink) shadow-[0_16px_40px_-18px_var(--c)]">
    <div class="pointer-events-none absolute -top-10 -right-10 size-36 rounded-full bg-white/15"></div>
    <div class="relative flex gap-4 p-4 sm:p-5">
      ' . (!empty($p['photo']) ? '<img src="/m/' . self::e($code) . '/' . self::e($p['photo']) . '" alt="" loading="lazy" class="size-24 shrink-0 rounded-2xl object-cover ring-2 ring-white/40 sm:size-28">' : '') . '
      <div class="min-w-0 flex-1">
        <p class="text-[10.5px] font-bold tracking-[.22em] uppercase opacity-80">' . (!empty($p['days']) ? $W['promoToday'] . ' · ' . Menu::DAY[$t['day']] : $W['promo']) . '</p>
        <h3 class="mt-1 ' . $titleCls . ' text-balance">' . self::e($p['title']) . '</h3>
        ' . (!empty($p['text']) ? '<p class="mt-1 text-[14px] leading-snug text-pretty opacity-85">' . self::e($p['text']) . '</p>' : '') . '
        ' . (isset($p['price']) && $p['price'] !== null ? '<p class="mt-2 text-[1.35rem] leading-none font-extrabold tabular-nums">' . self::e(Menu::fmtMoney($p['price'], $cur)) . '</p>' : '') . '
      </div>
    </div></article>';
        }
        return $h . '</section>';
    }

    /** Secciones con horario que ahora no se muestran */
    private static function laterHtml(array $later, bool $none, array $W): string
    {
        if (!$later) return '';
        return '<section class="mx-4 mt-8 rounded-[1.4rem] bg-(--sf2) p-5 sm:mx-8 lg:mx-0">
    <p class="flex items-center gap-2 text-[13px] font-bold">' . self::CLOCK . ($none ? "En este horario no hay {$W['items']} disponibles" : 'En otros horarios') . '</p>
    <ul class="mt-3 space-y-1.5 text-[14px]">' . implode('', array_map(fn ($s) => '<li class="flex justify-between gap-3"><span class="font-medium">' . self::e($s['name']) . '</span><span class="text-right text-(--mu)">' . self::e(Menu::whenText($s['when'])) . '</span></li>', $later)) . '</ul>
  </section>';
    }

    /** Turnos o categorías: el que está abierto a esta hora sale elegido */
    private static function groupsInfo(array $m, array $sections, array $t): ?array
    {
        $list = array_values(array_filter($m['groups'] ?? [], function ($g) use ($sections) {
            foreach ($sections as $s) if (($s['group'] ?? '') === $g['id']) return true;
            return false;
        }));
        if (!$list) return null;
        $open = fn ($g) => ($m['mode'] ?? 'menu') === 'catalogo' || Menu::isOpen($g['when'] ?? null, $t);
        $cur = $list[0]['id'];
        foreach ($list as $g) if ($open($g)) { $cur = $g['id']; break; }
        return ['list' => $list, 'open' => $open, 'cur' => $cur];
    }

    private static function groupsHtml(?array $G, array $W, string $style): string
    {
        if (!$G) return '';
        $tabs = '';
        foreach ($G['list'] as $g) {
            $sub = $W['now'] ? (($G['open'])($g) ? (!empty($g['when']) ? $W['now'] . ' · ' . Menu::whenText($g['when']) : '') : Menu::whenText($g['when'] ?? null)) : '';
            $tabs .= $style === 'carta'
                ? '<button type="button" data-group="' . $g['id'] . '" class="group/t shrink-0 rounded-2xl px-4 py-2.5 text-left ring-1 ring-(--ln) transition bg-(--sf) [&.on]:bg-(--c) [&.on]:text-(--ink) [&.on]:ring-(--c)"><span class="block font-display text-[1.1rem] leading-tight font-[560]">' . self::e($g['name']) . '</span>' . ($sub ? '<span class="mt-0.5 block text-[11.5px] font-medium opacity-75">' . self::e($sub) . '</span>' : '') . '</button>'
                : '<button type="button" data-group="' . $g['id'] . '" class="shrink-0 rounded-2xl bg-(--sf2) px-4 py-2.5 text-left transition [&.on]:bg-(--c) [&.on]:text-(--ink) [&.on]:shadow-md"><span class="block text-[15px] leading-tight font-extrabold">' . self::e($g['name']) . '</span>' . ($sub ? '<span class="mt-0.5 block text-[11.5px] font-semibold opacity-75">' . self::e($sub) . '</span>' : '') . '</button>';
        }
        $notes = '';
        foreach ($G['list'] as $g) if (!($G['open'])($g)) {
            $notes .= '<p data-gnote="' . $g['id'] . '" hidden class="mt-3 flex items-start gap-2 rounded-2xl bg-(--sf2) px-4 py-3 text-[13.5px] text-(--mu)"><span class="mt-0.5 shrink-0">' . self::CLOCK . '</span><span><b class="font-semibold text-(--tx)">' . self::e($g['name']) . '</b> · ' . self::e(Menu::whenText($g['when'] ?? null)) . '. ' . $W['closed'] . ': puedes ver lo que hay.</span></p>';
        }
        return '<div data-groups data-cur="' . $G['cur'] . '" class="px-4 pt-6 sm:px-8"><p class="mb-2 text-[11px] font-bold tracking-[.22em] text-(--mu) uppercase">' . $W['groups'] . '</p>
    <div class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="' . $W['groups'] . '">' . $tabs . '</div>' . $notes . '</div>';
    }

    private static function whenChip(array $s): string
    {
        return !empty($s['when']) ? '<span class="mt-1.5 inline-flex items-center gap-1.5 text-[12px] font-medium text-(--mu)">' . self::CLOCK . self::e(Menu::whenText($s['when'])) . '</span>' : '';
    }

    /** Preparación común a los dos estilos */
    private static function prep(array $m, string $code): array
    {
        $W = Menu::WORDS[$m['mode'] ?? 'menu'] ?? Menu::WORDS['menu'];
        $cur = $m['currency'] ?? 'MXN';
        $t = Menu::nowMx();
        $withItems = array_values(array_filter($m['sections'] ?? [], fn ($s) => !empty($s['items'])));
        $useTurns = !empty($m['groups']);
        $sections = array_values(array_filter($withItems, fn ($s) => $useTurns || Menu::isOpen($s['when'] ?? null, $t)));
        $later = $useTurns ? [] : array_values(array_filter($withItems, fn ($s) => !Menu::isOpen($s['when'] ?? null, $t)));
        $G = self::groupsInfo($m, $sections, $t);
        $priceOf = function ($it) use ($cur) {
            if (!empty($it['variants'])) {
                return count($it['variants']) > 1 ? 'Desde ' . Menu::fmtMoney(min(array_column($it['variants'], 'price')), $cur) : Menu::fmtMoney($it['variants'][0]['price'], $cur);
            }
            return Menu::fmtMoney($it['price'] ?? null, $cur);
        };
        $photo = fn ($id) => $id ? "/m/{$code}/{$id}" : '';
        $q = fn ($it) => self::e(self::norm(implode(' ', array_merge([$it['name'], $it['description'] ?? ''], array_map(fn ($tg) => Menu::tagLabel($m, $tg), $it['tags'] ?? [])))));
        $groupOf = function ($it) use ($sections, $G) {
            if (!$G) return '';
            foreach ($sections as $s) foreach ($s['items'] as $x) if ($x['id'] === $it['id']) return $s['group'] ?? '';
            return '';
        };
        $featured = [];
        foreach ($sections as $s) foreach ($s['items'] as $it) if (in_array('recomendado', $it['tags'] ?? [], true) && ($it['available'] ?? true)) $featured[] = $it;
        $featured = array_slice($featured, 0, 10);
        $hours = !empty($m['hours']) ? array_values(array_filter(array_map('trim', explode("\n", $m['hours'])), fn ($l) => $l !== '')) : [];
        $total = 0;
        foreach ($sections as $s) $total += count($s['items']);
        return compact('W', 'cur', 't', 'useTurns', 'sections', 'later', 'G', 'priceOf', 'photo', 'q', 'groupOf', 'featured', 'hours', 'total');
    }

    private static function remember(array &$data, array $m, array $it, string $cur, callable $photo): void
    {
        $data[$it['id']] = [
            'n' => $it['name'], 'd' => $it['description'] ?? '', 'p' => !empty($it['variants']) ? '' : Menu::fmtMoney($it['price'] ?? null, $cur),
            'v' => array_map(fn ($v) => [$v['label'], Menu::fmtMoney($v['price'], $cur)], $it['variants'] ?? []),
            't' => array_map(fn ($tg) => Menu::tagLabel($m, $tg), $it['tags'] ?? []), 'a' => (bool) ($it['available'] ?? true), 'ph' => $photo($it['photo'] ?? null),
        ];
    }

    private static function meta(array $m, string $base, string $W_title, string $desc, string $ogImg, string $theme): string
    {
        return '<title>' . self::e($m['name']) . ' · ' . $W_title . '</title>
<meta name="description" content="' . self::e($desc) . '">
<meta property="og:title" content="' . self::e($m['name']) . ' · ' . $W_title . '"><meta property="og:description" content="' . self::e($desc) . '"><meta property="og:type" content="website">
' . ($ogImg ? '<meta property="og:image" content="' . self::e($base . $ogImg) . '">' : '') . '<meta name="theme-color" content="' . $theme . '">';
    }

    private static function hoursDetails(array $hours, string $detailsCls, string $summaryExtra, string $ulCls): string
    {
        if (!$hours) return '';
        return '<details class="group ' . $detailsCls . '">
      <summary class="flex cursor-pointer list-none items-center gap-2 ' . $summaryExtra . ' font-medium [&::-webkit-details-marker]:hidden"><span class="text-(--ca)">' . Html::cicon('clock', 'size-4') . '</span><span class="min-w-0 flex-1 truncate">' . self::e($hours[0]) . '</span>
        ' . (count($hours) > 1 ? self::CHEVRON_DOWN : '') . '</summary>
      ' . (count($hours) > 1 ? '<ul class="' . $ulCls . '">' . implode('', array_map(fn ($h) => '<li>' . self::e($h) . '</li>', array_slice($hours, 1))) . '</ul>' : '') . '</details>';
    }

    // ==================== Estilo «Carta» ====================
    private static function carta(array $m, string $code, string $base): string
    {
        extract(self::prep($m, $code));
        $ink = Html::lum($m['color']) > 0.45 ? '#18181b' : '#ffffff';
        $wa = !empty($m['whatsapp']) ? Card::waNumber($m['whatsapp']) : '';
        $grid = ($m['layout'] ?? 'lista') === 'cuadricula';
        $data = [];
        $tag = fn ($tg) => '<span class="rounded-full bg-(--sf2) px-2 py-0.5 text-[11px] font-medium text-(--mu)">' . self::e(Menu::tagLabel($m, $tg)) . '</span>';
        $soldOut = '<span class="rounded-full bg-red-500/10 px-2 py-0.5 text-[11px] font-semibold text-red-600">' . $W['soldOut'] . '</span>';
        $secNo = function ($s, $i) use ($G, $sections) {
            if (!$G) return $i + 1;
            if (empty($s['group'])) return 0;
            $k = 0;
            foreach ($sections as $x) if (($x['group'] ?? '') === $s['group']) { $k++; if ($x['id'] === $s['id']) return $k; }
            return 0;
        };
        $placeholder = fn ($name, $cls) => '<span class="' . $cls . ' grid place-items-center bg-(--c)/12 font-display text-3xl font-[500] text-(--ca)">' . self::e(Html::initials($name)) . '</span>';

        $rowHtml = function ($it) use (&$data, $m, $cur, $photo, $priceOf, $q, $tag, $soldOut) {
            self::remember($data, $m, $it, $cur, $photo);
            $avail = $it['available'] ?? true;
            $price = $priceOf($it);
            $vars = count($it['variants'] ?? []) > 1 ? implode(' · ', array_map(fn ($v) => self::e($v['label']) . ' <b class="font-semibold text-(--tx)">' . self::e(Menu::fmtMoney($v['price'], $cur)) . '</b>', $it['variants'])) : '';
            $tags = $it['tags'] ?? [];
            return '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" class="flex w-full gap-4 py-5 text-left transition active:opacity-70 lg:border-b lg:border-(--ln) ' . ($avail ? '' : 'opacity-55') . '">
      <span class="flex min-w-0 flex-1 flex-col">
        <span class="flex items-baseline gap-2"><span class="font-display text-[1.2rem] leading-snug font-[520] tracking-[-.01em]">' . self::e($it['name']) . '</span>
          ' . ($price && !$vars ? '<span class="min-w-3 flex-1 translate-y-[-.3em] border-b-2 border-dotted border-(--ln)" aria-hidden="true"></span><span class="shrink-0 font-semibold tabular-nums">' . self::e($price) . '</span>' : '') . '</span>
        ' . (!empty($it['description']) ? '<span class="mt-1 line-clamp-2 text-[14px] leading-relaxed text-(--mu)">' . self::e($it['description']) . '</span>' : '') . '
        ' . ($vars ? '<span class="mt-1.5 text-[14px] text-(--mu) tabular-nums">' . $vars . '</span>' : '') . '
        ' . ($tags || !$avail ? '<span class="mt-2.5 flex flex-wrap gap-1.5">' . ($avail ? '' : $soldOut) . implode('', array_map($tag, $tags)) . '</span>' : '') . '
      </span>
      ' . (!empty($it['photo']) ? '<img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="size-[5.75rem] shrink-0 self-start rounded-2xl bg-(--sf2) object-cover shadow-sm ring-1 ring-black/5">' : '') . '
    </button>';
        };
        $cardHtml = function ($it) use (&$data, $m, $cur, $photo, $priceOf, $q, $placeholder, $W) {
            self::remember($data, $m, $it, $cur, $photo);
            $avail = $it['available'] ?? true;
            $price = $priceOf($it);
            return '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" class="group flex flex-col text-left ' . ($avail ? '' : 'opacity-60') . '">
      <span class="relative block aspect-[4/5] overflow-hidden rounded-[1.4rem] bg-(--sf2) shadow-sm ring-1 ring-black/5">
        ' . (!empty($it['photo']) ? '<img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="size-full object-cover transition duration-300 group-active:scale-105">' : $placeholder($it['name'], 'size-full')) . '
        ' . ($price ? '<span class="absolute bottom-2.5 left-2.5 rounded-full bg-(--sf)/92 px-2.5 py-1 text-sm font-bold text-(--tx) shadow-sm backdrop-blur tabular-nums">' . self::e($price) . '</span>' : '') . '
        ' . ($avail ? '' : '<span class="absolute top-2.5 left-2.5 rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-semibold text-red-600">' . $W['soldOut'] . '</span>') . '
      </span>
      <span class="mt-2.5 line-clamp-2 font-display text-[1.05rem] leading-snug font-[520]">' . self::e($it['name']) . '</span>
      ' . (!empty($it['description']) ? '<span class="mt-0.5 line-clamp-1 text-[13px] text-(--mu)">' . self::e($it['description']) . '</span>' : '') . '
    </button>';
        };
        $featuredHtml = '';
        if ($featured) {
            $items = '';
            foreach ($featured as $it) {
                self::remember($data, $m, $it, $cur, $photo);
                $price = $priceOf($it);
                $items .= '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" data-fg="' . $groupOf($it) . '" class="w-[15.5rem] shrink-0 snap-start overflow-hidden rounded-[1.6rem] bg-(--sf) text-left shadow-sm ring-1 ring-(--ln) transition active:scale-[.98]">
        ' . (!empty($it['photo']) ? '<img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="aspect-[4/3] w-full bg-(--sf2) object-cover">' : $placeholder($it['name'], 'aspect-[4/3] w-full')) . '
        <span class="block p-4"><span class="flex items-center gap-1.5 text-[10px] font-bold tracking-[.2em] text-(--ca) uppercase">★ ' . $W['star'] . '</span>
          <span class="mt-1.5 line-clamp-1 block font-display text-[1.15rem] font-[540]">' . self::e($it['name']) . '</span>
          ' . ($price ? '<span class="mt-1 block text-[15px] font-semibold tabular-nums">' . self::e($price) . '</span>' : '') . '</span></button>';
            }
            $featuredHtml = '<section data-featured class="mt-8">
    <div class="flex items-baseline justify-between px-5 sm:px-8"><h2 class="font-display text-[1.45rem] font-[560] tracking-tight">' . $W['featuredLong'] . '</h2><span class="text-xs text-(--mu)">' . (count($featured) > 1 ? 'Desliza →' : '') . '</span></div>
    <div class="mt-4 flex snap-x snap-mandatory gap-3.5 overflow-x-auto scroll-px-5 px-5 pb-2 [scrollbar-width:none] sm:px-8 [&::-webkit-scrollbar]:hidden">
      ' . $items . '
    </div></section>';
        }
        $chip = fn ($href, $ic, $label, $ext) => '<a href="' . self::e($href) . '" ' . ($ext ? 'target="_blank" rel="noopener"' : '') . ' class="inline-flex max-w-[80vw] shrink-0 items-center gap-2 rounded-full bg-(--sf) px-3.5 py-2 text-[13px] font-medium shadow-xs ring-1 ring-(--ln) transition active:scale-[.97]"><span class="shrink-0 text-(--ca)">' . $ic . '</span><span class="truncate">' . self::e($label) . '</span></a>';
        $info = array_filter([
            !empty($m['address']) ? $chip('https://www.google.com/maps/search/?api=1&query=' . Util::encodeURIComponent($m['address']), Html::cicon('pin', 'size-4'), $m['address'], true) : '',
            !empty($m['phone']) ? $chip(Card::telLink($m['phone']), Html::cicon('phone', 'size-4'), 'Llamar', false) : '',
            $wa ? $chip("https://wa.me/{$wa}", Html::waIcon('size-4'), 'WhatsApp', true) : '',
        ]);
        $desc = ($m['tagline'] ?? '') ?: $W['digital'];
        $ogImg = $photo($m['cover'] ?? null ?: ($m['logo'] ?? null));
        $secHtml = '';
        foreach ($sections as $i => $s) {
            $no = $secNo($s, $i);
            $nItems = count($s['items']);
            $secHtml .= '<section id="s-' . $s['id'] . '" data-sec="' . $s['id'] . '" data-g="' . ($G ? ($s['group'] ?? '') : '') . '" class="scroll-mt-16 px-5 pt-11 sm:px-8 lg:scroll-mt-8 lg:px-0 lg:first:pt-2">
    <div class="flex items-end justify-between gap-4 border-b border-(--tx)/15 pb-3">
      <div class="min-w-0">' . ($no ? '<p class="text-[11px] font-bold tracking-[.28em] text-(--ca) tabular-nums">' . str_pad((string) $no, 2, '0', STR_PAD_LEFT) . '</p>' : '') . '
        <h2 class="mt-1 font-display text-[1.95rem] leading-[1.05] font-[560] tracking-[-.02em] text-balance">' . self::e($s['name']) . '</h2>' . ($useTurns ? '' : self::whenChip($s)) . '</div>
      <span class="shrink-0 pb-1 text-xs text-(--mu)">' . $nItems . ' ' . ($nItems === 1 ? $W['item'] : $W['items']) . '</span>
    </div>
    ' . (!empty($s['description']) ? '<p class="mt-3 font-display text-[1.05rem] leading-relaxed font-[380] text-pretty text-(--mu)">' . self::e($s['description']) . '</p>' : '') . '
    ' . ($grid ? '<div class="mt-5 grid grid-cols-2 gap-x-3.5 gap-y-6 sm:grid-cols-3 xl:grid-cols-4">' . implode('', array_map($cardHtml, $s['items'])) . '</div>'
                : '<div class="divide-y divide-(--ln) lg:grid lg:grid-cols-2 lg:gap-x-12 lg:divide-y-0">' . implode('', array_map($rowHtml, $s['items'])) . '</div>') . '
  </section>';
        }
        $theme = ($m['theme'] ?? 'claro') === 'oscuro' ? 'oscuro' : 'claro';
        $grain = Html::grain('.5');
        if ($sections) {
            $chips = '';
            foreach ($sections as $s) $chips .= '<a href="#s-' . $s['id'] . '" data-chip="' . $s['id'] . '" data-g="' . ($G ? ($s['group'] ?? '') : '') . '" class="relative shrink-0 py-3.5 text-[14px] font-semibold whitespace-nowrap text-(--mu) transition after:absolute after:inset-x-0 after:bottom-0 after:h-[3px] after:origin-left after:scale-x-0 after:rounded-full after:bg-(--c) after:transition lg:border-b lg:border-(--ln) lg:py-3 lg:font-display lg:text-[1.05rem] lg:whitespace-normal lg:after:hidden lg:hover:text-(--tx) [&.on]:text-(--tx) [&.on]:after:scale-x-100 lg:[&.on]:text-(--ca)">' . self::e($s['name']) . '</a>';
            $mainHtml = '<div class="lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:items-start lg:gap-12 lg:px-8 lg:pt-10">
  <nav class="sticky top-0 z-20 mt-8 border-b border-(--ln) bg-(--bg)/92 backdrop-blur-md lg:top-8 lg:mt-0 lg:border-0 lg:bg-transparent lg:backdrop-blur-none" aria-label="Secciones del ' . $W['the'] . '">
    <div class="flex items-center gap-1 pr-5 pl-3 sm:pr-8 sm:pl-6 lg:flex-col lg:items-stretch lg:px-0">
      <button type="button" data-search-toggle aria-label="Buscar en el ' . $W['the'] . '" class="grid size-10 shrink-0 place-items-center rounded-full text-(--tx) transition hover:bg-(--sf2) lg:hidden">' . self::SEARCH . '</button>
      <p class="hidden pb-2 text-[11px] font-bold tracking-[.28em] text-(--ca) uppercase lg:block">' . $W['title'] . '</p>
      <div data-chips class="flex min-w-0 gap-6 overflow-x-auto px-2 [scrollbar-width:none] lg:flex-col lg:gap-0 lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden">
        ' . $chips . '
      </div>
    </div>
    <div data-search hidden class="px-5 pb-3 sm:px-8 lg:block! lg:px-0 lg:pt-4 lg:pb-0"><input type="search" data-search-input placeholder="Buscar en ' . $total . ' ' . $W['items'] . '…" autocomplete="off" enterkeyhint="search"
      class="w-full rounded-full bg-(--sf) px-4 py-2.5 text-base text-(--tx) ring-1 ring-(--ln) outline-none placeholder:text-(--mu) focus:ring-2 focus:ring-(--c)"></div>
  </nav>
  <div class="min-w-0">
  ' . $secHtml . '
  <p data-empty hidden class="px-6 py-16 text-center text-(--mu)">No encontramos nada con esa búsqueda.</p>
  ' . self::laterHtml($later, false, $W) . '</div></div>';
        } else {
            $mainHtml = $later ? self::laterHtml($later, true, $W) : '<div class="mx-5 mt-10 rounded-[1.6rem] bg-(--sf) px-6 py-14 text-center ring-1 ring-(--ln)"><span class="mx-auto grid size-14 place-items-center rounded-full bg-(--sf2) text-(--ca)">' . (($m['mode'] ?? 'menu') === 'catalogo' ? self::BAG : self::PLATE) . '</span><p class="mt-4 font-display text-xl font-[540]">' . $W['preparing'] . '</p><p class="mt-1 text-sm text-(--mu)">Vuelve a escanear el código en un momento.</p></div>';
        }
        return '<!doctype html><html lang="es"><head>' . Html::head() . '
<link rel="preload" href="/fonts/fraunces-latin.woff2" as="font" type="font/woff2" crossorigin>
' . self::meta($m, $base, $W['title'], $desc, $ogImg, $theme === 'oscuro' ? '#0f0e0c' : '#f6f2ea') . '
</head>
<body class="min-h-dvh bg-(--bg) text-(--tx)" style="' . self::THEMES[$theme] . ';--c:' . self::e($m['color']) . ';--ink:' . $ink . '">
<div class="pointer-events-none fixed inset-0 opacity-[.1] mix-blend-multiply" style="background-image:' . $grain . '" aria-hidden="true"></div>
<main class="relative mx-auto w-full max-w-2xl pb-12 lg:max-w-6xl">
  <header>
    <div class="relative h-[20rem] overflow-hidden sm:mx-4 sm:mt-4 sm:rounded-[2rem] lg:h-[24rem]">
      ' . (!empty($m['cover']) ? '<img src="' . self::e($photo($m['cover'])) . '" alt="" class="absolute inset-0 size-full object-cover">'
            : '<div class="absolute inset-0 bg-(--c)" style="background-image:radial-gradient(at 15% 10%,color-mix(in oklab,var(--c) 55%,#fff) 0,transparent 50%),radial-gradient(at 90% 30%,color-mix(in oklab,var(--c) 55%,#000) 0,transparent 55%)"></div>
           <div class="absolute inset-0 opacity-50 mix-blend-overlay" style="background-image:' . $grain . '"></div>') . '
      <div class="absolute inset-0 bg-linear-to-t from-black/85 via-black/30 to-black/15"></div>
      <button type="button" data-share data-url="' . self::e("{$base}/r/{$code}") . '" data-title="' . self::e($m['name']) . '" aria-label="Compartir ' . $W['the'] . '" class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-black/30 text-white ring-1 ring-white/25 backdrop-blur-md transition hover:bg-black/45">' . Html::cicon('share') . '</button>
      <div class="absolute inset-x-0 bottom-0 p-6 text-white sm:p-8">
        ' . (!empty($m['logo']) ? '<img src="' . self::e($photo($m['logo'])) . '" alt="" class="mb-4 size-16 rounded-2xl bg-white object-cover shadow-lg ring-2 ring-white/80">' : '') . '
        <p class="text-[11px] font-semibold tracking-[.35em] text-white/70 uppercase">' . $W['title'] . '</p>
        <h1 class="mt-1 font-display text-[2.7rem] leading-[.98] font-[560] tracking-[-.025em] text-balance">' . self::e($m['name']) . '</h1>
        ' . (!empty($m['tagline']) ? '<p class="mt-2.5 max-w-md text-[15px] leading-relaxed text-pretty text-white/80">' . self::e($m['tagline']) . '</p>' : '') . '
      </div>
    </div>
    ' . ($info ? '<div class="mt-4 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none] sm:px-8 [&::-webkit-scrollbar]:hidden">' . implode('', $info) . '</div>' : '') . '
    ' . self::hoursDetails($hours, 'mx-5 mt-2.5 rounded-2xl bg-(--sf) text-sm shadow-xs ring-1 ring-(--ln) sm:mx-8', 'px-4 py-3', 'space-y-1 px-4 pb-3 pl-10 text-(--mu)') . '
  </header>

  ' . self::promosHtml($m, $code, $cur, $t, 'font-display text-[1.45rem] leading-tight font-[560]', $W) . '
  ' . $featuredHtml . '
  ' . self::groupsHtml($G, $W, 'carta') . '

  ' . $mainHtml . '

  ' . (!empty($m['note']) ? '<p class="mx-5 mt-12 border-t border-(--ln) pt-5 text-center font-display text-[15px] leading-relaxed font-[380] whitespace-pre-line text-(--mu) sm:mx-8">' . self::e($m['note']) . '</p>' : '') . '
  <footer class="px-6 pt-10 text-center text-xs text-(--mu)"><a href="https://skyzotecnology.online/" target="_blank" rel="noopener" class="transition hover:opacity-80">' . $W['digital'] . ' hecho con <b>Skyzo</b></a></footer>
</main>

' . self::tail($data, 'font-display text-[2rem] leading-[1.05] font-[560] tracking-[-.02em]', $W);
    }

    // ==================== Estilo «Moderno» ====================
    private static function moderno(array $m, string $code, string $base): string
    {
        extract(self::prep($m, $code));
        $ink = Html::lum($m['color']) > 0.45 ? '#18181b' : '#ffffff';
        $wa = !empty($m['whatsapp']) ? Card::waNumber($m['whatsapp']) : '';
        $grid = ($m['layout'] ?? 'lista') === 'cuadricula';
        $data = [];
        $initialsTile = fn ($name, $cls) => '<span class="' . $cls . ' grid place-items-center bg-linear-to-br from-(--c)/25 to-(--c)/5 text-2xl font-extrabold text-(--ca)">' . self::e(Html::initials($name)) . '</span>';
        $smallTags = fn ($it) => implode('', array_map(fn ($tg) => '<span class="rounded-md bg-(--sf2) px-1.5 py-0.5 text-[11px] font-medium text-(--mu)">' . self::e(Menu::tagLabel($m, $tg)) . '</span>', array_filter($it['tags'] ?? [], fn ($tg) => $tg !== 'recomendado')));
        $soldOutChip = '<span class="absolute inset-x-0 bottom-0 bg-black/60 py-1 text-center text-[11px] font-bold tracking-wide text-white uppercase">' . $W['soldOut'] . '</span>';

        $rowHtml = function ($it) use (&$data, $m, $cur, $photo, $priceOf, $q, $smallTags, $soldOutChip, $W) {
            self::remember($data, $m, $it, $cur, $photo);
            $avail = $it['available'] ?? true;
            $price = $priceOf($it);
            $star = in_array('recomendado', $it['tags'] ?? [], true);
            return '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" class="flex w-full gap-4 border-b border-(--ln) py-4 text-left transition last:border-b-0 active:opacity-70 lg:last:border-b">
      <span class="flex min-w-0 flex-1 flex-col">
        ' . ($star ? '<span class="mb-1 text-[11px] font-bold tracking-wide text-(--ca) uppercase">★ ' . $W['star'] . '</span>' : '') . '
        <span class="text-[15.5px] leading-snug font-semibold ' . ($avail ? '' : 'text-(--mu)') . '">' . self::e($it['name']) . '</span>
        ' . (!empty($it['description']) ? '<span class="mt-1 line-clamp-2 text-[13.5px] leading-relaxed text-(--mu)">' . self::e($it['description']) . '</span>' : '') . '
        <span class="mt-2 flex flex-wrap items-center gap-1.5">' . ($price ? '<span class="mr-1 text-[15px] font-bold tabular-nums ' . ($avail ? '' : 'text-(--mu) line-through decoration-1') . '">' . self::e($price) . '</span>' : '') . '
          ' . ($avail ? '' : '<span class="rounded-md bg-red-500/10 px-1.5 py-0.5 text-[11px] font-semibold text-red-600">' . $W['soldOut'] . '</span>') . $smallTags($it) . '</span>
      </span>
      ' . (!empty($it['photo']) ? '<span class="relative size-[6.75rem] shrink-0 self-center overflow-hidden rounded-2xl bg-(--sf2)"><img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="size-full object-cover ' . ($avail ? '' : 'grayscale') . '">' . ($avail ? '' : $soldOutChip) . '</span>' : '') . '
    </button>';
        };
        $cardHtml = function ($it) use (&$data, $m, $cur, $photo, $priceOf, $q, $initialsTile, $soldOutChip, $W) {
            self::remember($data, $m, $it, $cur, $photo);
            $avail = $it['available'] ?? true;
            $price = $priceOf($it);
            return '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" class="group flex flex-col text-left">
      <span class="relative block aspect-square overflow-hidden rounded-2xl bg-(--sf2)">
        ' . (!empty($it['photo']) ? '<img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="size-full object-cover transition duration-300 group-active:scale-105 ' . ($avail ? '' : 'grayscale') . '">' : $initialsTile($it['name'], 'size-full')) . '
        ' . (in_array('recomendado', $it['tags'] ?? [], true) ? '<span class="absolute top-2 left-2 rounded-full bg-white/95 px-2 py-0.5 text-[10px] font-bold text-zinc-900 shadow-sm">★ ' . $W['star'] . '</span>' : '') . '
        ' . ($avail ? '' : $soldOutChip) . '
      </span>
      <span class="mt-2 line-clamp-2 text-[14.5px] leading-snug font-semibold">' . self::e($it['name']) . '</span>
      ' . ($price ? '<span class="mt-0.5 text-[14.5px] font-bold tabular-nums">' . self::e($price) . '</span>' : '') . '
    </button>';
        };
        $featuredHtml = '';
        if ($featured) {
            $items = '';
            foreach ($featured as $it) {
                self::remember($data, $m, $it, $cur, $photo);
                $price = $priceOf($it);
                $items .= '<button type="button" data-item="' . $it['id'] . '" data-q="' . $q($it) . '" data-fg="' . $groupOf($it) . '" class="relative aspect-[16/11] w-[78%] max-w-[19rem] shrink-0 snap-start overflow-hidden rounded-[1.25rem] bg-(--sf2) text-left">
        ' . (!empty($it['photo']) ? '<img src="' . self::e($photo($it['photo'])) . '" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">' : $initialsTile($it['name'], 'absolute inset-0')) . '
        <span class="absolute inset-0 bg-linear-to-t from-black/75 via-black/10 to-transparent"></span>
        <span class="absolute inset-x-0 bottom-0 p-3.5 text-white"><span class="line-clamp-1 block text-[16px] font-bold">' . self::e($it['name']) . '</span>' . ($price ? '<span class="mt-0.5 block text-sm font-semibold text-white/85 tabular-nums">' . self::e($price) . '</span>' : '') . '</span></button>';
            }
            $featuredHtml = '<section data-featured class="pt-7">
    <h2 class="px-4 text-[1.3rem] font-extrabold tracking-[-.02em] sm:px-8">' . $W['featured'] . '</h2>
    <div class="mt-3 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-4 px-4 pb-1 [scrollbar-width:none] sm:scroll-px-8 sm:px-8 [&::-webkit-scrollbar]:hidden">
      ' . $items . '
    </div></section>';
        }
        $act = fn ($href, $ic, $label, $ext) => '<a href="' . self::e($href) . '" ' . ($ext ? 'target="_blank" rel="noopener"' : '') . ' class="flex min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl bg-(--sf2) px-2 py-2.5 text-[12.5px] font-semibold transition active:scale-[.97]"><span class="shrink-0 text-(--ca)">' . $ic . '</span><span class="max-w-full truncate">' . $label . '</span></a>';
        $actions = array_filter([
            !empty($m['address']) ? $act('https://www.google.com/maps/search/?api=1&query=' . Util::encodeURIComponent($m['address']), Html::cicon('pin', 'size-5'), 'Cómo llegar', true) : '',
            !empty($m['phone']) ? $act(Card::telLink($m['phone']), Html::cicon('phone', 'size-5'), 'Llamar', false) : '',
            $wa ? $act("https://wa.me/{$wa}", Html::waIcon('size-5'), 'WhatsApp', true) : '',
        ]);
        $desc = ($m['tagline'] ?? '') ?: $W['digital'];
        $ogImg = $photo($m['cover'] ?? null ?: ($m['logo'] ?? null));
        $secHtml = '';
        foreach ($sections as $s) {
            $secHtml .= '<section id="s-' . $s['id'] . '" data-sec="' . $s['id'] . '" data-g="' . ($G ? ($s['group'] ?? '') : '') . '" class="scroll-mt-16 px-4 pt-7 sm:px-8 lg:scroll-mt-8 lg:px-0 lg:first:pt-0">
    <h2 class="flex items-baseline gap-2 text-[1.3rem] font-extrabold tracking-[-.02em]">' . self::e($s['name']) . '<span class="text-sm font-medium text-(--mu)">' . count($s['items']) . '</span></h2>' . ($useTurns ? '' : self::whenChip($s)) . '
    ' . (!empty($s['description']) ? '<p class="mt-1 text-[14px] text-pretty text-(--mu)">' . self::e($s['description']) . '</p>' : '') . '
    ' . ($grid ? '<div class="mt-4 grid grid-cols-2 gap-x-3 gap-y-5 sm:grid-cols-3 xl:grid-cols-4">' . implode('', array_map($cardHtml, $s['items'])) . '</div>' : '<div class="mt-1 lg:grid lg:grid-cols-2 lg:gap-x-10">' . implode('', array_map($rowHtml, $s['items'])) . '</div>') . '
  </section>';
        }
        $theme = ($m['theme'] ?? 'claro') === 'oscuro' ? 'oscuro' : 'claro';
        $grain = Html::grain('.5');
        if ($sections) {
            $chips = '';
            foreach ($sections as $s) $chips .= '<a href="#s-' . $s['id'] . '" data-chip="' . $s['id'] . '" data-g="' . ($G ? ($s['group'] ?? '') : '') . '" class="shrink-0 rounded-full bg-(--sf2) px-4 py-2 text-[13.5px] font-semibold whitespace-nowrap transition lg:rounded-xl lg:bg-transparent lg:py-2.5 lg:text-[14.5px] lg:whitespace-normal lg:hover:bg-(--sf2) [&.on]:bg-(--c) [&.on]:text-(--ink)">' . self::e($s['name']) . '</a>';
            $mainHtml = '<div class="px-4 pt-5 sm:px-8"><label class="flex items-center gap-2.5 rounded-2xl bg-(--sf2) px-4 py-3 text-(--mu)">' . self::SEARCH . '
    <input type="search" data-search-input placeholder="Buscar en ' . $total . ' ' . $W['items'] . '" autocomplete="off" enterkeyhint="search" class="w-full bg-transparent text-base text-(--tx) outline-none placeholder:text-(--mu)"></label></div>
  ' . $featuredHtml . '
  ' . self::groupsHtml($G, $W, 'moderno') . '
  <div class="lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:items-start lg:gap-10 lg:px-8 lg:pt-8">
  <nav class="sticky top-0 z-20 mt-5 border-b border-(--ln) bg-(--bg)/95 backdrop-blur-md lg:top-6 lg:mt-0 lg:border-0 lg:bg-transparent lg:backdrop-blur-none" aria-label="Secciones del ' . $W['the'] . '">
    <p class="hidden px-1 pb-2 text-[11px] font-bold tracking-[.2em] text-(--mu) uppercase lg:block">Secciones</p>
    <div data-chips class="flex gap-2 overflow-x-auto px-4 py-3 [scrollbar-width:none] sm:px-8 lg:flex-col lg:gap-1 lg:overflow-visible lg:p-0 [&::-webkit-scrollbar]:hidden">
      ' . $chips . '
    </div>
  </nav>
  <div class="min-w-0">
  ' . $secHtml . '
  <p data-empty hidden class="px-6 py-16 text-center text-(--mu)">No encontramos nada con esa búsqueda.</p>
  ' . self::laterHtml($later, false, $W) . '</div></div>';
        } else {
            $mainHtml = $later ? self::laterHtml($later, true, $W) : '<div class="mx-4 mt-8 rounded-[1.6rem] bg-(--sf2) px-6 py-14 text-center sm:mx-8"><span class="mx-auto grid size-14 place-items-center rounded-full bg-(--sf) text-(--ca)">' . (($m['mode'] ?? 'menu') === 'catalogo' ? self::BAG : self::PLATE) . '</span><p class="mt-4 text-lg font-bold">' . $W['preparing'] . '</p><p class="mt-1 text-sm text-(--mu)">Vuelve a escanear el código en un momento.</p></div>';
        }
        return '<!doctype html><html lang="es"><head>' . Html::head() . '
' . self::meta($m, $base, $W['title'], $desc, $ogImg, $theme === 'oscuro' ? '#0d0d0f' : '#ffffff') . '
</head>
<body class="min-h-dvh bg-(--bg) text-(--tx)" style="' . self::MODERNO[$theme] . ';--c:' . self::e($m['color']) . ';--ink:' . $ink . '">
<main class="mx-auto w-full max-w-2xl pb-14 lg:max-w-6xl">
  <header class="relative">
    <div class="relative h-56 overflow-hidden sm:mx-4 sm:mt-4 sm:h-72 sm:rounded-[1.75rem] lg:h-96">
      ' . (!empty($m['cover']) ? '<img src="' . self::e($photo($m['cover'])) . '" alt="" class="absolute inset-0 size-full object-cover">'
            : '<div class="absolute inset-0 bg-(--c)" style="background-image:radial-gradient(at 20% 10%,color-mix(in oklab,var(--c) 50%,#fff) 0,transparent 55%),radial-gradient(at 90% 80%,color-mix(in oklab,var(--c) 55%,#000) 0,transparent 60%)"></div>
           <div class="absolute inset-0 opacity-40 mix-blend-overlay" style="background-image:' . $grain . '"></div>') . '
      <div class="absolute inset-0 bg-linear-to-b from-black/30 via-transparent to-black/10"></div>
      <button type="button" data-share data-url="' . self::e("{$base}/r/{$code}") . '" data-title="' . self::e($m['name']) . '" aria-label="Compartir ' . $W['the'] . '" class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-white/95 text-zinc-900 shadow-md transition active:scale-95">' . Html::cicon('share') . '</button>
    </div>
    <div class="relative z-10 mx-4 -mt-16 rounded-[1.6rem] bg-(--sf) p-5 shadow-[0_18px_50px_-18px_rgb(0_0_0/.35)] ring-1 ring-black/[.04] sm:mx-8 lg:p-7">
      <div class="flex items-start gap-4">
        ' . (!empty($m['logo']) ? '<img src="' . self::e($photo($m['logo'])) . '" alt="" class="size-16 shrink-0 rounded-2xl bg-(--sf2) object-cover ring-1 ring-black/5">'
            : '<span class="grid size-16 shrink-0 place-items-center rounded-2xl bg-(--c) text-xl font-extrabold text-(--ink)">' . self::e(Html::initials($m['name'])) . '</span>') . '
        <div class="min-w-0 flex-1 pt-0.5"><h1 class="text-[1.55rem] leading-[1.1] font-extrabold tracking-[-.025em] text-balance">' . self::e($m['name']) . '</h1>
          ' . (!empty($m['tagline']) ? '<p class="mt-1 text-[14px] leading-snug text-pretty text-(--mu)">' . self::e($m['tagline']) . '</p>' : '') . '</div>
      </div>
      ' . self::hoursDetails($hours, 'mt-4 border-t border-(--ln) pt-3 text-[14px]', '', 'mt-1.5 space-y-0.5 pl-6 text-(--mu)') . '
      ' . ($actions ? '<div class="mt-4 flex gap-2">' . implode('', $actions) . '</div>' : '') . '
    </div>
  </header>

  ' . self::promosHtml($m, $code, $cur, $t, 'text-[1.2rem] leading-tight font-extrabold tracking-[-.01em]', $W) . '
  ' . $mainHtml . '

  ' . (!empty($m['note']) ? '<p class="mx-4 mt-10 rounded-2xl bg-(--sf2) px-4 py-3.5 text-[13.5px] leading-relaxed whitespace-pre-line text-(--mu) sm:mx-8">' . self::e($m['note']) . '</p>' : '') . '
  <footer class="px-6 pt-10 text-center text-xs text-(--mu)"><a href="https://skyzotecnology.online/" target="_blank" rel="noopener" class="transition hover:opacity-80">' . $W['digital'] . ' hecho con <b>Skyzo</b></a></footer>
</main>
' . self::tail($data, 'text-[1.75rem] leading-[1.1] font-extrabold tracking-[-.025em]', $W);
    }

    /** Ventana de detalle de un platillo y el script de la página (comunes a los dos estilos) */
    private static function tail(array $data, string $nameCls, array $W): string
    {
        $json = Util::jsonForScript((object) $data);
        $soldOutLong = json_encode($W['soldOutLong'], JSON_UNESCAPED_UNICODE);
        return '<dialog data-dialog class="m-auto mb-0 max-h-[92dvh] w-full max-w-lg overflow-hidden rounded-t-[2rem] bg-(--sf) p-0 text-(--tx) shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:mb-auto sm:rounded-[2rem]">
  <div class="relative flex max-h-[92dvh] flex-col">
    <div data-d-photo class="shrink-0"></div>
    <button type="button" data-d-close aria-label="Cerrar" class="absolute top-3 right-3 z-10 grid size-10 place-items-center rounded-full bg-black/45 text-white backdrop-blur">' . self::CLOSE . '</button>
    <div class="overflow-y-auto px-6 pt-6 pb-4">
      <h3 data-d-name class="pr-10 ' . $nameCls . '"></h3>
      <div data-d-tags class="mt-3 flex flex-wrap gap-1.5"></div>
      <p data-d-desc class="mt-3 text-[15px] leading-relaxed whitespace-pre-line text-(--mu)"></p>
      <ul data-d-variants class="mt-5 divide-y divide-(--ln) rounded-2xl bg-(--sf2)"></ul>
      <p data-d-price class="mt-5 text-2xl font-bold tabular-nums"></p>
    </div>
    <div class="h-[max(1.5rem,env(safe-area-inset-bottom))] shrink-0"></div>
  </div>
</dialog>
<p data-toast hidden class="fixed bottom-6 left-1/2 z-40 -translate-x-1/2 rounded-full bg-zinc-900 px-4 py-2 text-sm text-white shadow-lg">Enlace copiado</p>
<script type="application/json" id="menu-data">' . $json . '</script>
<script>
' . str_replace('__SOLD_OUT_LONG__', $soldOutLong, self::SCRIPT) . '
</script>
</body></html>';
    }

    private const SCRIPT = <<<'JS'
(function () {
  var D = JSON.parse(document.getElementById('menu-data').textContent);
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var MARKS = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');
  var norm = function (s) { return s.normalize('NFD').replace(MARKS, '').toLowerCase(); };

  // Compartir
  var share = $('[data-share]');
  share.addEventListener('click', async function () {
    var data = { title: share.dataset.title, url: share.dataset.url };
    try { if (navigator.share) { await navigator.share(data); return; } } catch (e) { if (e && e.name === 'AbortError') return; }
    try { await navigator.clipboard.writeText(share.dataset.url); var t = $('[data-toast]'); t.hidden = false; setTimeout(function () { t.hidden = true; }, 2000); } catch (e) {}
  });

  // Barra de secciones: marca la sección que se está viendo
  var nav = $('nav[aria-label]'), bar = $('[data-chips]'), chips = $$('[data-chip]'), secs = $$('[data-sec]'), current = null;
  var wide = function () { return window.matchMedia('(min-width: 1024px)').matches; };
  var navH = function () { return nav && !wide() ? nav.offsetHeight : 0; };
  function mark(id) {
    if (id === current) return; current = id;
    chips.forEach(function (c) {
      var on = c.dataset.chip === id; c.classList.toggle('on', on);
      if (on && bar && !wide()) bar.scrollTo({ left: c.offsetLeft - bar.clientWidth / 2 + c.clientWidth / 2, behavior: 'smooth' });
    });
  }
  var ticking = false;
  function spy() {
    ticking = false;
    var top = navH() + 24, id = null, vis = secs.filter(function (s) { return !s.hidden; });
    vis.forEach(function (s) { if (s.getBoundingClientRect().top - top <= 0) id = s.dataset.sec; });
    if (!id && vis.length) id = vis[0].dataset.sec;
    if (vis.length && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) id = vis[vis.length - 1].dataset.sec;
    mark(id);
  }
  window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(spy); } }, { passive: true });
  spy();
  chips.forEach(function (c) {
    c.addEventListener('click', function (e) {
      e.preventDefault(); var s = document.getElementById('s-' + c.dataset.chip); if (!s) return;
      var y = s.getBoundingClientRect().top + window.scrollY - navH() + 1 - (wide() ? 24 : 0);
      window.scrollTo({ top: y, behavior: 'smooth' }); mark(c.dataset.chip);
    });
  });

  // Buscador
  var toggle = $('[data-search-toggle]'), box = $('[data-search]'), input = $('[data-search-input]'), empty = $('[data-empty]'), featured = $('[data-featured]');
  if (toggle) toggle.addEventListener('click', function () {
    box.hidden = !box.hidden;
    if (!box.hidden) { input.focus(); nav.scrollIntoView({ block: 'start' }); } else { input.value = ''; filter(); }
  });
  // Turnos o categorías: solo se ven las secciones del elegido (y las que no tienen turno). Al buscar se busca en todos.
  var groups = $('[data-groups]'), curG = groups ? groups.dataset.cur : '', gtabs = $$('[data-group]');
  function filter() {
    var q = input ? norm(input.value.trim()) : '', any = false;
    if (featured) {
      var fv = 0;
      $$('[data-fg]', featured).forEach(function (f) { var show = !curG || !f.dataset.fg || f.dataset.fg === curG; f.hidden = !show; if (show) fv++; });
      featured.hidden = !!q || fv === 0;
    }
    secs.forEach(function (s) {
      var inG = !curG || !!q || !s.dataset.g || s.dataset.g === curG, n = 0;
      $$('[data-item]', s).forEach(function (it) { var show = inG && (!q || it.dataset.q.indexOf(q) >= 0); it.hidden = !show; if (show) n++; });
      s.hidden = n === 0; if (n) any = true;
      var chip = $('[data-chip="' + s.dataset.sec + '"]'); if (chip) chip.hidden = n === 0;
    });
    gtabs.forEach(function (b) {
      var on = b.dataset.group === curG; b.classList.toggle('on', on); b.setAttribute('aria-selected', on);
      if (on) { var row = b.parentNode; row.scrollTo({ left: b.offsetLeft - row.offsetLeft - 16, behavior: 'smooth' }); }
    });
    $$('[data-gnote]').forEach(function (n) { n.hidden = !!q || n.dataset.gnote !== curG; });
    if (empty) empty.hidden = any;
    current = null; spy();
  }
  if (input) input.addEventListener('input', filter);
  gtabs.forEach(function (b) {
    b.addEventListener('click', function () {
      curG = b.dataset.group; if (input && input.value) input.value = '';
      filter();
      var to = groups.getBoundingClientRect().top + window.scrollY - 8;
      if (window.scrollY > to) window.scrollTo({ top: to, behavior: 'smooth' });
    });
  });
  if (groups) filter();

  // Detalle de cada elemento
  var dlg = $('[data-dialog]');
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  $$('[data-item]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = D[b.dataset.item]; if (!d) return;
      var ph = $('[data-d-photo]', dlg); ph.innerHTML = '';
      if (d.ph) { var img = el('img', 'aspect-[4/3] w-full bg-(--sf2) object-cover'); img.src = d.ph; img.alt = ''; ph.appendChild(img); }
      $('[data-d-name]', dlg).textContent = d.n;
      var tags = $('[data-d-tags]', dlg); tags.innerHTML = '';
      if (!d.a) tags.appendChild(el('span', 'rounded-full bg-red-500/10 px-2.5 py-1 text-xs font-semibold text-red-600', __SOLD_OUT_LONG__));
      d.t.forEach(function (t) { tags.appendChild(el('span', 'rounded-full bg-(--sf2) px-2.5 py-1 text-xs font-medium text-(--mu)', t)); });
      tags.hidden = !tags.children.length;
      var desc = $('[data-d-desc]', dlg); desc.textContent = d.d; desc.hidden = !d.d;
      var vs = $('[data-d-variants]', dlg); vs.innerHTML = '';
      d.v.forEach(function (v) { var li = el('li', 'flex items-center justify-between gap-4 px-4 py-3.5'); li.appendChild(el('span', 'font-medium', v[0])); li.appendChild(el('span', 'font-bold tabular-nums', v[1])); vs.appendChild(li); });
      vs.hidden = !d.v.length;
      var pr = $('[data-d-price]', dlg); pr.textContent = d.p; pr.hidden = !d.p;
      dlg.showModal(); dlg.querySelector('[data-d-close]').focus();
    });
  });
  $('[data-d-close]', dlg).addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
})();
JS;

    public static function render(array $m, string $code, string $base): string
    {
        $m += ['color' => '#b45309', 'name' => '', 'sections' => []];
        $html = ($m['style'] ?? 'moderno') === 'carta' ? self::carta($m, $code, $base) : self::moderno($m, $code, $base);
        if (MenuChat::enabled() && MenuChat::onFor($m) && Menu::itemCount($m) > 0) {
            $end = strrpos($html, '</body></html>');
            if ($end !== false) $html = substr($html, 0, $end) . self::chat($m, $code) . substr($html, $end);
        }
        return $html;
    }

    /**
     * Chat «¿Qué te recomiendo?»: botón flotante y ventana de conversación (ver MenuChat).
     * Las respuestas se pintan como texto (textContent), nunca como HTML.
     */
    private static function chat(array $m, string $code): string
    {
        $cat = ($m['mode'] ?? 'menu') === 'catalogo';
        $title = $cat ? '¿Te ayudo a elegir?' : '¿Qué te recomiendo?';
        $hello = $cat ? '¡Hola! Cuéntame qué buscas y te ayudo a elegir del catálogo.' : '¡Hola! Cuéntame qué se te antoja y te ayudo a elegir del menú.';
        $chips = $cat ? ['¿Qué me recomiendas?', 'Lo más vendido', 'Algo para regalar', 'Lo más económico']
            : ['¿Qué me recomiendas?', '¿Qué es lo más pedido?', 'Algo ligero', 'Opciones vegetarianas', 'Algo para compartir'];
        $staff = $cat ? 'el personal' : 'el mesero';
        $chipsHtml = implode('', array_map(fn ($c) => '<button type="button" data-chat-chip class="shrink-0 rounded-full bg-(--sf2) px-3.5 py-2 text-[13.5px] font-medium ring-1 ring-(--ln) transition active:scale-95">' . self::e($c) . '</button>', $chips));
        $sparkles = Html::cicon('sparkles');

        return '<div aria-hidden="true" class="h-24"></div>
<button type="button" data-chat-open class="fixed right-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 flex items-center gap-2 rounded-full bg-(--c) py-3 pr-5 pl-4 text-[15px] font-semibold text-white shadow-xl shadow-black/25 transition active:scale-95">' . $sparkles . $title . '</button>
<dialog data-chat aria-label="' . $title . '" class="m-auto mb-0 h-[88dvh] max-h-[720px] w-full max-w-lg overflow-hidden rounded-t-[2rem] bg-(--sf) p-0 text-(--tx) shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:mb-auto sm:h-[80dvh] sm:rounded-[2rem]">
  <div class="flex h-full flex-col">
    <div class="flex shrink-0 items-center gap-3 border-b border-(--ln) px-5 py-4">
      <span class="grid size-10 shrink-0 place-items-center rounded-full bg-(--c) text-white">' . $sparkles . '</span>
      <div class="min-w-0 flex-1"><p class="leading-tight font-semibold">' . $title . '</p><p class="truncate text-[13px] text-(--mu)">Asistente con IA · solo conoce ' . ($cat ? 'este catálogo' : 'este menú') . '</p></div>
      <button type="button" data-chat-close aria-label="Cerrar" class="grid size-10 shrink-0 place-items-center rounded-full bg-(--sf2)">' . self::CLOSE . '</button>
    </div>
    <div data-chat-log aria-live="polite" class="flex-1 space-y-3 overflow-y-auto px-4 py-4">
      <p class="w-fit max-w-[85%] rounded-2xl rounded-tl-md bg-(--sf2) px-4 py-2.5 text-[15px] leading-relaxed">' . $hello . '</p>
    </div>
    <div data-chat-chips class="flex shrink-0 gap-2 overflow-x-auto px-4 pb-3">' . $chipsHtml . '</div>
    <form data-chat-form class="flex shrink-0 items-end gap-2 border-t border-(--ln) px-4 pt-3">
      <textarea data-chat-input rows="1" maxlength="300" placeholder="Escribe tu pregunta…" aria-label="Tu pregunta" class="max-h-28 min-h-11 flex-1 resize-none rounded-2xl bg-(--sf2) px-4 py-2.5 text-[15px] outline-none focus:ring-2 focus:ring-(--c)"></textarea>
      <button type="submit" data-chat-send aria-label="Enviar" class="grid size-11 shrink-0 place-items-center rounded-full bg-(--c) text-white transition active:scale-95 disabled:opacity-40">' . Html::cicon('send') . '</button>
    </form>
    <p class="shrink-0 px-4 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))] text-center text-[11.5px] text-(--mu)">Lo contesta una IA y puede equivocarse. Confirma precios y alergias con ' . $staff . '.</p>
  </div>
</dialog>
<script>
(function () {
  var code = ' . json_encode($code) . ', dlg = document.querySelector("[data-chat]"), log = dlg.querySelector("[data-chat-log]"), form = dlg.querySelector("[data-chat-form]");
  var input = dlg.querySelector("[data-chat-input]"), send = dlg.querySelector("[data-chat-send]"), chips = dlg.querySelector("[data-chat-chips]");
  var history = [], busy = false;
  function bubble(text, who) {
    var p = document.createElement("p");
    p.className = who === "user" ? "ml-auto w-fit max-w-[85%] rounded-2xl rounded-tr-md bg-(--c) px-4 py-2.5 text-[15px] leading-relaxed whitespace-pre-line text-white"
      : who === "error" ? "w-fit max-w-[85%] rounded-2xl rounded-tl-md bg-red-500/10 px-4 py-2.5 text-[14px] text-red-600"
      : "w-fit max-w-[85%] rounded-2xl rounded-tl-md bg-(--sf2) px-4 py-2.5 text-[15px] leading-relaxed whitespace-pre-line";
    p.textContent = text; log.appendChild(p); log.scrollTop = log.scrollHeight; return p;
  }
  async function ask(text) {
    text = text.trim(); if (!text || busy) return;
    busy = true; send.disabled = true; chips.hidden = true; input.value = ""; input.style.height = "";
    bubble(text, "user"); history.push({ role: "user", content: text });
    var wait = bubble("Pensando…", "bot"); wait.classList.add("animate-pulse", "text-(--mu)");
    try {
      var r = await fetch("/chat/" + encodeURIComponent(code), { method: "POST", headers: { "Content-Type": "application/json", "Accept": "application/json" }, body: JSON.stringify({ messages: history.slice(-12) }) });
      var j = await r.json().catch(function () { return {}; });
      wait.remove();
      if (r.ok && j.reply) { bubble(j.reply, "bot"); history.push({ role: "assistant", content: j.reply }); }
      else { history.pop(); bubble(j.error || "No pude contestar. Intenta de nuevo.", "error"); }
    } catch (e) { wait.remove(); history.pop(); bubble("Sin conexión. Revisa tu internet e intenta de nuevo.", "error"); }
    busy = false; send.disabled = false;
  }
  document.querySelector("[data-chat-open]").addEventListener("click", function () { dlg.showModal(); input.focus(); });
  dlg.querySelector("[data-chat-close]").addEventListener("click", function () { dlg.close(); });
  dlg.addEventListener("click", function (e) { if (e.target === dlg) dlg.close(); });
  form.addEventListener("submit", function (e) { e.preventDefault(); ask(input.value); });
  input.addEventListener("keydown", function (e) { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); ask(input.value); } });
  input.addEventListener("input", function () { input.style.height = ""; input.style.height = Math.min(input.scrollHeight, 112) + "px"; });
  chips.querySelectorAll("[data-chat-chip]").forEach(function (b) { b.addEventListener("click", function () { ask(b.textContent); }); });
})();
</script>
';
    }
}
