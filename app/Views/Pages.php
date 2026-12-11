<?php

namespace App\Views;

use App\Support\Util;

/** Páginas del servidor: inicio de sesión, mensajes, acceso del cliente y edición de un código. */
class Pages
{
    private static function e($s): string { return Util::esc($s); }
    private static function i(string $n, string $c = 'size-5'): string { return Html::icon($n, $c); }

    private static function mark(string $cls = 'size-10'): string
    {
        return '<span class="grid ' . $cls . ' shrink-0 place-items-center rounded-xl bg-linear-to-br from-indigo-400 to-indigo-700 text-white shadow-lg shadow-indigo-900/40 ring-1 ring-white/15">' . self::i('qr', 'size-5') . '</span>';
    }

    private static function brand(string $cls = ''): string
    {
        return '<a href="/" class="flex items-center gap-3 ' . $cls . '">' . self::mark() . '<span class="font-display text-[1.5rem] leading-none font-[560] tracking-tight">Skyzo</span></a>';
    }

    public const JS = <<<'JS'
<script>
document.querySelectorAll('[data-eye]').forEach(function(b){b.addEventListener('click',function(){var i=b.parentNode.querySelector('input'),s=i.type==='password';
i.type=s?'text':'password';b.textContent=s?'Ocultar':'Ver';b.setAttribute('aria-label',s?'Ocultar contraseña':'Mostrar contraseña');i.focus();});});
document.querySelectorAll('form[data-busy]').forEach(function(f){f.addEventListener('submit',function(){var b=f.querySelector('button[type=submit]');if(b){b.disabled=true;b.textContent=f.dataset.busy;}});});
document.querySelectorAll('[data-drop]').forEach(function(z){var i=z.querySelector('input[type=file]'),t=z.querySelector('[data-drop-text]');
i.addEventListener('change',function(){if(i.files[0])t.textContent=i.files[0].name;});
['dragenter','dragover'].forEach(function(e){z.addEventListener(e,function(ev){ev.preventDefault();z.classList.add('border-indigo-500');});});
['dragleave','drop'].forEach(function(e){z.addEventListener(e,function(ev){ev.preventDefault();z.classList.remove('border-indigo-500');});});
z.addEventListener('drop',function(ev){if(ev.dataTransfer.files[0]){i.files=ev.dataTransfer.files;t.textContent=i.files[0].name;}});});
</script>
JS;

    private static function page(string $title, string $body, $wide = false): string
    {
        $w = $wide === 'xl' ? 'max-w-2xl' : ($wide ? 'max-w-lg' : 'max-w-md');
        return '<!doctype html><html lang="es"><head>' . Html::head() . '<title>' . self::e($title) . '</title></head>
<body class="min-h-dvh">
<div class="pointer-events-none fixed inset-x-0 top-0 -z-10 h-72 bg-[#0c0c11]"><div class="absolute inset-0 bg-[radial-gradient(70%_80%_at_20%_0%,rgb(99_102_241/.4),transparent_70%)]"></div></div>
<main class="mx-auto flex min-h-dvh w-full ' . $w . ' flex-col px-4 pt-8 pb-10">
  ' . self::brand('mb-8 justify-center text-white') . '
  <div class="card p-6 shadow-2xl shadow-zinc-900/10 sm:p-8">' . $body . '</div>
  <p class="mt-6 text-center text-xs text-zinc-400 dark:text-zinc-500">skyzotecnology.online</p>
</main>' . self::JS . '</body></html>';
    }

    private static function appPage(string $title, string $body, ?object $client): string
    {
        return '<!doctype html><html lang="es"><head>' . Html::head() . '<title>' . self::e($title) . '</title></head>
<body class="min-h-dvh bg-[#f6f6f8] dark:bg-zinc-950">
<header class="sticky top-0 z-30 border-b border-zinc-900/[.06] bg-white/85 backdrop-blur-xl dark:border-white/[.06] dark:bg-zinc-950/85">
  <div class="mx-auto flex h-16 w-full max-w-6xl items-center gap-3 px-4 sm:px-6">
    <a href="/cliente" class="flex min-w-0 items-center gap-2.5">' . self::mark('size-9') . '<span class="font-display text-xl leading-none font-[560] tracking-tight">Skyzo</span></a>
    ' . ($client ? '<span class="hidden min-w-0 truncate border-l border-zinc-200 pl-3 text-sm text-zinc-500 sm:block dark:border-zinc-800">' . self::e($client->name) . '</span>' : '') . '
    <nav class="ml-auto flex items-center gap-1"><a href="/cliente" class="btn btn-ghost btn-sm">' . self::i('qr', 'size-4') . '<span class="hidden sm:inline">Mis códigos</span></a>
      <form method="post" action="/cliente/salir"><button type="submit" class="btn btn-ghost btn-sm">' . self::i('out', 'size-4') . '<span class="hidden sm:inline">Salir</span></button></form></nav>
  </div>
</header>
<main class="mx-auto w-full max-w-6xl px-4 pt-6 pb-14 sm:px-6 sm:pt-10">' . $body . '</main>
<p class="pb-8 text-center text-xs text-zinc-400 dark:text-zinc-500">skyzotecnology.online</p>
' . self::JS . '</body></html>';
    }

    private static function pwField(string $name, string $placeholder, string $autocomplete, bool $autofocus = false): string
    {
        return '<div class="relative"><input type="password" name="' . $name . '" placeholder="' . $placeholder . '" required autocomplete="' . $autocomplete . '"
   autocapitalize="none" autocorrect="off" spellcheck="false" class="field pr-20!" ' . ($autofocus ? 'autofocus' : '') . '>
   <button type="button" data-eye aria-label="Mostrar contraseña" class="btn btn-ghost btn-sm absolute inset-y-1 right-1">Ver</button></div>';
    }

    public static function errHtml(?string $e): string { return $e ? '<div class="alert-error" role="alert">' . self::i('alert') . '<span>' . self::e($e) . '</span></div>' : ''; }
    public static function okHtml(?string $e): string { return $e ? '<div class="alert-ok" role="status">' . self::i('check') . '<span>' . self::e($e) . '</span></div>' : ''; }

    private static function heading(string $title, string $sub = ''): string
    {
        return '<div class="mb-6"><h1 class="font-display text-[1.75rem] leading-tight font-[560] tracking-[-.015em] text-balance">' . $title . '</h1>'
            . ($sub ? '<p class="mt-1.5 text-sm text-zinc-500 dark:text-zinc-400">' . $sub . '</p>' : '') . '</div>';
    }

    private static function iconBubble(string $name, string $tone = 'indigo'): string
    {
        return '<div class="mb-5 grid size-12 place-items-center rounded-full ' . ($tone === 'amber'
            ? 'bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400' : 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400') . '">' . self::i($name, 'size-6') . '</div>';
    }

    public static function message(string $title, string $text, string $extra = ''): string
    {
        return self::page($title, self::iconBubble('alert', 'amber') . self::heading(self::e($title), self::e($text)) . $extra);
    }

    // ---------- Panel del administrador: inicio de sesión en dos pasos ----------
    private const MINI_QR = '<svg viewBox="0 0 21 21" class="size-full" shape-rendering="crispEdges" aria-hidden="true"><path fill="currentColor" d="M0 0h7v7H0zM1 1v5h5V1zM2 2h3v3H2zM14 0h7v7h-7zm1 1v5h5V1zm1 1h3v3h-3zM0 14h7v7H0zm1 1v5h5v-5zm1 1h3v3H2zM8 0h1v1H8zm2 0h2v1h-2zm-1 2h2v2H9zm3 1h1v2h-1zM8 5h1v3H8zm2 3h3v1h-3zm4 0h1v2h-1zm2 0h3v1h-3zm4 1h1v3h-1zM8 10h2v1H8zm3 0h1v3h-1zm2 1h2v1h-2zm4 0h2v2h-2zM0 8h2v1H0zm3 0h3v1H3zM1 10h3v2H1zm4 1h2v2H5zm4 2h2v2H9zm4 1h1v3h-1zm2 0h3v1h-3zm4 2h2v1h-2zM8 16h2v1H8zm3 1h2v2h-2zm4 1h2v3h-2zm3 2h3v1h-3zM9 19h1v2H9z"/></svg>';

    private static function authPage(string $title, string $body): string
    {
        $bars = [38, 52, 44, 70, 58, 86, 100];
        $feature = fn ($ic, $t, $d) => '<li class="flex gap-3.5"><span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white/[.06] text-indigo-300 ring-1 ring-white/10">' . self::i($ic, 'size-[18px]') . '</span>
    <span><span class="block text-sm font-semibold text-white">' . $t . '</span><span class="block text-sm text-zinc-400">' . $d . '</span></span></li>';
        $barsHtml = '';
        foreach ($bars as $k => $h) $barsHtml .= '<span class="flex-1 rounded-t-md ' . ($k === count($bars) - 1 ? 'bg-indigo-400' : 'bg-white/15') . '" style="height:' . $h . '%"></span>';
        return '<!doctype html><html lang="es"><head>' . Html::head() . '<title>' . self::e($title) . '</title></head>
<body class="min-h-dvh bg-white dark:bg-zinc-950">
<div class="grid min-h-dvh grid-cols-1 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
  <section class="relative hidden overflow-hidden bg-[#0c0c11] px-12 py-10 text-white lg:flex lg:flex-col xl:px-16">
    <div class="pointer-events-none absolute -top-32 -left-24 size-[34rem] rounded-full bg-indigo-600/30 blur-3xl"></div>
    <div class="pointer-events-none absolute -right-24 -bottom-40 size-[30rem] rounded-full bg-violet-600/20 blur-3xl"></div>
    <svg class="pointer-events-none absolute inset-0 size-full text-white/[.04]" aria-hidden="true"><defs><pattern id="g" width="44" height="44" patternUnits="userSpaceOnUse"><path d="M44 0H0v44" fill="none" stroke="currentColor"/></pattern></defs><rect width="100%" height="100%" fill="url(#g)"/></svg>
    ' . self::brand('relative') . '
    <div class="relative my-auto max-w-lg py-10">
      <p class="text-xs font-semibold tracking-[.25em] text-indigo-300 uppercase">QR · NFC · Tarjetas · Menús</p>
      <h2 class="mt-4 font-display text-[3.4rem] leading-[1] font-[520] tracking-[-.03em] text-balance">Tus códigos, <span class="text-indigo-300">siempre al día.</span></h2>
      <p class="mt-5 max-w-md text-[15px] leading-relaxed text-zinc-400">Cambia a dónde llevan tus códigos y chips sin volver a imprimir, publica tarjetas y menús, y mide cada lectura.</p>
      <div class="relative mt-10 h-52 [@media(max-height:640px)]:hidden">
        <div class="absolute top-8 left-0 z-10 w-40 -rotate-6 rounded-2xl bg-white p-3 text-zinc-900 shadow-2xl shadow-black/60">
          <div class="aspect-square text-zinc-900">' . self::MINI_QR . '</div>
          <p class="mt-2 text-center font-mono text-[10px] text-zinc-500">' . self::e(parse_url((string) config('qr.base_url'), PHP_URL_HOST) ?: 'localhost') . '</p>
        </div>
        <div class="absolute top-0 left-44 w-64 rotate-3 rounded-2xl bg-white/[.07] p-4 shadow-2xl shadow-black/40 ring-1 ring-white/15 backdrop-blur-md">
          <p class="flex items-center gap-2 text-xs text-zinc-400">' . self::i('chart', 'size-4 text-indigo-300') . 'Lecturas · 7 días</p>
          <p class="mt-2 font-display text-4xl font-[560] tracking-tight">128 <span class="align-middle font-sans text-xs font-semibold text-emerald-400">+24 %</span></p>
          <div class="mt-3 flex h-14 items-end gap-1.5">' . $barsHtml . '</div>
        </div>
      </div>
      <ul class="mt-8 space-y-4 [@media(max-height:860px)]:hidden">
        ' . $feature('swap', 'Cambia el destino cuando quieras', 'El código impreso no cambia; lo que muestra, sí.') . '
        ' . $feature('phone', 'Tarjetas y menús digitales', 'Con fotos, precios y datos para transferir.') . '
        ' . $feature('chart', 'Estadísticas de cada lectura', 'Por día, país, dispositivo y QR o NFC.') . '
      </ul>
    </div>
    <p class="relative text-xs text-zinc-500">© Skyzo · skyzotecnology.online</p>
  </section>
  <section class="flex min-h-dvh flex-col">
    <div class="relative overflow-hidden bg-[#0c0c11] px-6 pt-8 pb-16 text-white lg:hidden">
      <div class="pointer-events-none absolute -top-24 -left-16 size-80 rounded-full bg-indigo-600/35 blur-3xl"></div>
      ' . self::brand('relative') . '
      <p class="relative mt-6 font-display text-[2rem] leading-[1.05] font-[520] tracking-[-.02em]">Tus códigos, <span class="text-indigo-300">siempre al día.</span></p>
    </div>
    <div class="flex flex-1 items-start justify-center px-5 lg:items-center lg:px-12">
      <div class="relative -mt-8 w-full max-w-sm rounded-3xl bg-white p-6 shadow-2xl shadow-zinc-900/10 ring-1 ring-zinc-900/5 lg:mt-0 lg:rounded-none lg:p-0 lg:shadow-none lg:ring-0 dark:bg-zinc-950">
        ' . $body . '
      </div>
    </div>
    <p class="flex items-center justify-center gap-1.5 px-6 py-6 text-center text-xs text-zinc-400 dark:text-zinc-500">' . self::i('shield', 'size-4') . 'Conexión cifrada · acceso con usuario y contraseña</p>
  </section>
</div>' . self::JS . '</body></html>';
    }

    private const BIG = 'field py-2.5! text-[15px]!';

    public static function login(string $error = '', string $user = ''): string
    {
        $big = self::BIG;
        return self::authPage('Entrar · Skyzo', '
    <h1 class="font-display text-[2.3rem] leading-[1.05] font-[560] tracking-[-.02em]">Bienvenido de nuevo</h1>
    <p class="mt-2 text-[15px] text-zinc-500 dark:text-zinc-400">Entra a tu panel para administrar tus códigos.</p>
    <form method="post" action="/login" data-busy="Entrando…" class="mt-8 space-y-5">
      <div><label class="field-label" for="user">Usuario</label>
        <input id="user" name="user" value="' . self::e($user) . '" required autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" class="' . $big . '" ' . ($user ? '' : 'autofocus') . '></div>
      <div><label class="field-label" for="password">Contraseña</label>
        <div class="relative"><input id="password" type="password" name="password" placeholder="••••••••" required autocomplete="current-password" autocapitalize="none" autocorrect="off" spellcheck="false" class="' . $big . ' pr-20!" ' . ($user ? 'autofocus' : '') . '>
          <button type="button" data-eye aria-label="Mostrar contraseña" class="btn btn-ghost btn-sm absolute inset-y-1.5 right-1.5">Ver</button></div></div>
      ' . self::errHtml($error) . '
      <button type="submit" class="btn btn-primary w-full py-3! text-[15px]!">Entrar al panel ' . self::i('arrow', 'size-4') . '</button>
    </form>');
    }

    public static function emptyQr(string $code): string
    {
        return self::page('Código sin contenido', '
    ' . self::iconBubble('qr') . '
    ' . self::heading('Este código todavía no tiene contenido', 'Si es de tu negocio, entra a tu cuenta para configurarlo.') . '
    <a class="btn btn-primary w-full py-2.5!" href="/cliente?next=' . Util::encodeURIComponent('/editar/' . $code) . '">' . self::i('key') . ' Entrar a mi cuenta</a>
    <p class="mt-4 text-center text-xs text-zinc-500">¿Todavía no tienes cuenta? Pídesela a Skyzo.</p>');
    }

    public const FLASH = ['enlace' => 'Listo: tu código ya lleva al nuevo enlace.', 'archivo' => 'Listo: tu código ya muestra el archivo.', 'tarjeta' => 'Listo: tu tarjeta de presentación ya está publicada.', 'wifi' => 'Listo: tu código ya muestra los datos de tu red Wi-Fi.'];
    private const TAB_LABEL = ['enlace' => 'Enlace', 'archivo' => 'Archivo', 'tarjeta' => 'Tarjeta', 'menu' => 'Menú o catálogo', 'wifi' => 'Wi-Fi'];

    public static function fmtSize($n): string
    {
        $n = (int) $n;
        return $n >= 1048576 ? number_format($n / 1048576, 1) . ' MB' : max(1, (int) round($n / 1024)) . ' KB';
    }

    /** Estadísticas del dueño (si el administrador se lo permite) */
    private static function statsBlock(array $st): string
    {
        $counts = [];
        foreach ($st['days'] ?? [] as $d) $counts[$d['day']] = $d['n'];
        $days = [];
        $mx = time() - 6 * 3600;
        for ($i = 29; $i >= 0; $i--) { $k = gmdate('Y-m-d', $mx - $i * 86400); $days[] = ['k' => $k, 'n' => $counts[$k] ?? 0]; }
        $max = max(1, ...array_column($days, 'n'));
        $W = 300; $H = 64; $bw = $W / count($days);
        $bars = '';
        foreach ($days as $i => $d) {
            $h = $d['n'] ? max(2, $d['n'] / $max * ($H - 2)) : 0;
            $bars .= '<rect x="' . number_format($i * $bw + $bw * .15, 1, '.', '') . '" y="' . number_format($H - $h, 1, '.', '') . '" width="' . number_format($bw * .7, 1, '.', '') . '" height="' . number_format($h, 1, '.', '') . '" rx="1" class="fill-indigo-500"><title>' . $d['k'] . ': ' . $d['n'] . '</title></rect>';
        }
        $src = [];
        foreach ($st['sources'] ?? [] as $x) $src[$x['k']] = $x['n'];
        $last = 'Todavía no';
        if (!empty($st['last'])) {
            $f = new \IntlDateFormatter('es_MX', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'America/Mexico_City', null, "d MMM, hh:mm a");
            $last = $f->format(new \DateTime($st['last'])) ?: $st['last'];
        }
        $n = fn ($v) => Util::nf($v ?? 0);
        $reports = '';
        if (!empty($st['reports'])) {
            $reports = '<div class="mt-4 flex flex-wrap gap-2 border-t border-zinc-200/70 pt-3 dark:border-zinc-700/60"><span class="w-full text-xs font-medium text-zinc-500">Reporte mensual</span>';
            foreach ($st['reports'] as $r) $reports .= '<a href="' . self::e($r['url']) . '" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">' . self::i('chart', 'size-4') . self::e($r['label']) . '</a>';
            $reports .= '</div>';
        }
        return '<section class="card p-5 sm:p-6">
    <p class="flex items-center gap-2 text-xs font-semibold tracking-[.14em] text-zinc-500 uppercase">' . self::i('chart', 'size-4 text-indigo-500') . 'Tus estadísticas</p>
    <div class="mt-4 grid grid-cols-3 gap-3 sm:max-w-xl">
      <div><p class="font-display text-[1.9rem] leading-none font-[560] tabular-nums">' . $n($st['total']) . '</p><p class="mt-1 text-xs text-zinc-500">lecturas en total</p></div>
      <div><p class="font-display text-[1.9rem] leading-none font-[560] tabular-nums">' . $n($st['week']) . '</p><p class="mt-1 text-xs text-zinc-500">últimos 7 días</p></div>
      <div><p class="font-display text-[1.9rem] leading-none font-[560] tabular-nums">' . $n($src['nfc'] ?? 0) . '</p><p class="mt-1 text-xs text-zinc-500">con el chip NFC</p></div>
    </div>
    <svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" class="mt-5 h-20 w-full sm:h-28" role="img" aria-label="Lecturas por día, últimos 30 días"><line x1="0" y1="' . ($H - .5) . '" x2="' . $W . '" y2="' . ($H - .5) . '" class="stroke-zinc-200 dark:stroke-zinc-700"/>' . $bars . '</svg>
    <div class="mt-1 flex justify-between text-[11px] text-zinc-400"><span>Hace 30 días</span><span>Hoy</span></div>
    <p class="mt-3 text-xs text-zinc-500">Última lectura: ' . self::e($last) . ' · ' . $n($src['qr'] ?? 0) . ' con el código QR</p>
    ' . $reports . '
  </section>';
    }

    /** Formulario de la tarjeta de presentación (lo usa el dueño del código) */
    private static function cardForm(string $base, string $code, array $c, string $hasPhoto, string $hasCover): string
    {
        $f = function ($name, $label, $o = []) use ($c) {
            $req = !empty($o['req']);
            $html = '<div class="' . (!empty($o['wide']) ? 'sm:col-span-2' : '') . '"><label class="field-label" for="c_' . $name . '">' . $label . ($req ? '' : ' <span class="font-normal text-zinc-400">(opcional)</span>') . '</label>
    ';
            $val = self::e($c[$name] ?? '');
            if (!empty($o['area'])) {
                $html .= '<textarea id="c_' . $name . '" name="' . $name . '" rows="3" maxlength="' . ($o['max'] ?? 300) . '" class="field resize-y" placeholder="' . ($o['ph'] ?? '') . '">' . $val . '</textarea>';
            } else {
                $html .= '<input id="c_' . $name . '" name="' . $name . '" value="' . $val . '" maxlength="' . ($o['max'] ?? 200) . '" ' . ($req ? 'required' : '') . ' ' . (!empty($o['type']) ? 'type="' . $o['type'] . '"' : '') . ' ' . (!empty($o['mode']) ? 'inputmode="' . $o['mode'] . '"' : '') . ' placeholder="' . ($o['ph'] ?? '') . '" autocapitalize="' . ($o['cap'] ?? 'sentences') . '" class="field">';
            }
            return $html . '</div>';
        };
        $legend = fn ($t) => '<p class="sm:col-span-2 mt-2 border-t border-zinc-100 pt-4 text-sm font-semibold dark:border-zinc-800">' . $t . '</p>';
        $styles = '';
        foreach ([['moderno', 'Moderno', 'Portada y bloques'], ['elegante', 'Elegante', 'Oscuro, con serifa'], ['clasica', 'Clásica', 'Papel y tarjeta física']] as [$v, $l, $h]) {
            $styles .= '
          <label class="cursor-pointer rounded-xl p-3 text-sm ring-1 ring-zinc-200 transition has-checked:ring-2 has-checked:ring-indigo-500 dark:ring-zinc-700">
            <input type="radio" name="style" value="' . $v . '" class="sr-only" ' . (($c['style'] ?? 'moderno') === $v ? 'checked' : '') . '>
            <span class="block font-semibold">' . $l . '</span><span class="block text-xs text-zinc-500">' . $h . '</span></label>';
        }
        return '<form method="post" action="' . $base . '/tarjeta" enctype="multipart/form-data" data-busy="Guardando…" data-card-form class="space-y-4">
    <div><span class="field-label">Portada <span class="font-normal text-zinc-400">(opcional)</span></span>
      <label class="relative grid h-28 cursor-pointer place-items-center overflow-hidden rounded-xl bg-zinc-100 text-sm text-zinc-500 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700" data-cover-preview>
        ' . ($hasCover ? '<img src="' . self::e($hasCover) . '" alt="" class="absolute inset-0 size-full object-cover">' : '<span class="flex items-center gap-2">' . self::i('upload') . 'Subir portada (foto horizontal)</span>') . '
        <input type="file" name="cover" accept="image/png,image/jpeg,image/webp" class="sr-only" data-cover></label>
      ' . ($hasCover ? '<label class="mt-1.5 flex items-center gap-2 text-xs text-zinc-500"><input type="checkbox" name="removeCover" value="1" class="accent-indigo-600"> Quitar la portada actual</label>' : '') . '</div>
    <div class="flex items-center gap-4">
      <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-full bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700" data-photo-preview>' . ($hasPhoto ? '<img src="' . self::e($hasPhoto) . '" alt="" class="size-full object-cover">' : self::i('upload', 'size-6')) . '</span>
      <div class="min-w-0 space-y-1.5"><label class="btn btn-secondary btn-sm cursor-pointer">' . self::i('upload') . ($hasPhoto ? 'Cambiar foto o logo' : 'Subir foto o logo') . '<input type="file" name="photo" accept="image/png,image/jpeg,image/webp" class="sr-only" data-photo></label>
        ' . ($hasPhoto ? '<label class="flex items-center gap-2 text-xs text-zinc-500"><input type="checkbox" name="removePhoto" value="1" class="accent-indigo-600"> Quitar la foto actual</label>' : '<p class="text-xs text-zinc-500">Cuadrada de preferencia. Se reduce sola.</p>') . '</div>
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      ' . $f('name', 'Nombre del negocio', ['req' => true, 'max' => 80, 'wide' => true, 'ph' => 'Café Aroma']) . '
      ' . $f('person', 'Tu nombre', ['max' => 80, 'ph' => 'Ana López']) . '
      ' . $f('title', 'Puesto', ['max' => 80, 'ph' => 'Gerente']) . '
      ' . $f('tagline', 'Descripción breve', ['area' => true, 'wide' => true, 'max' => 300, 'ph' => 'Café de especialidad y postres caseros.']) . '
      ' . $legend('Contacto') . '
      ' . $f('phone', 'Teléfono', ['type' => 'tel', 'mode' => 'tel', 'max' => 30, 'ph' => '871 123 4567']) . '
      ' . $f('whatsapp', 'WhatsApp', ['type' => 'tel', 'mode' => 'tel', 'max' => 30, 'ph' => '871 123 4567']) . '
      ' . $f('email', 'Correo', ['type' => 'email', 'mode' => 'email', 'max' => 120, 'cap' => 'none', 'ph' => 'contacto@minegocio.com']) . '
      ' . $f('website', 'Sitio web', ['mode' => 'url', 'max' => 300, 'cap' => 'none', 'ph' => 'minegocio.com']) . '
      ' . $legend('Ubicación y horario') . '
      ' . $f('address', 'Dirección', ['wide' => true, 'max' => 200, 'ph' => 'Av. Juárez 123, Centro, Torreón, Coah.']) . '
      ' . $f('maps', 'Enlace de Google Maps', ['wide' => true, 'mode' => 'url', 'max' => 600, 'cap' => 'none', 'ph' => 'https://maps.app.goo.gl/…']) . '
      ' . $f('hours', 'Horario', ['area' => true, 'wide' => true, 'max' => 300, 'ph' => "Lunes a viernes 9:00 a 19:00\nSábado 10:00 a 14:00"]) . '
      ' . $legend('Redes sociales (usuario o enlace)') . '
      ' . $f('instagram', 'Instagram', ['max' => 200, 'cap' => 'none', 'ph' => '@minegocio']) . '
      ' . $f('facebook', 'Facebook', ['max' => 200, 'cap' => 'none', 'ph' => 'minegocio']) . '
      ' . $f('tiktok', 'TikTok', ['max' => 200, 'cap' => 'none', 'ph' => '@minegocio']) . '
      ' . $f('linkedin', 'LinkedIn', ['max' => 200, 'cap' => 'none', 'ph' => 'ana-lopez']) . '
      ' . $f('x', 'X (Twitter)', ['max' => 200, 'cap' => 'none', 'ph' => '@minegocio']) . '
      ' . $f('youtube', 'YouTube', ['max' => 200, 'cap' => 'none', 'ph' => '@minegocio']) . '
      ' . $legend('Tarjeta · datos para transferir') . '
      <p class="-mt-2 text-xs text-zinc-500 sm:col-span-2">Solo si quieres recibir transferencias: cada número sale con un botón para copiarlo. Nunca pongas el CVV, la fecha de vencimiento ni el NIP.</p>
      ' . $f('bankName', 'Banco', ['max' => 60, 'ph' => 'BBVA']) . '
      ' . $f('bankHolder', 'Titular', ['max' => 80, 'ph' => 'Ana López Pérez']) . '
      ' . $f('bankCard', 'Número de tarjeta', ['max' => 30, 'mode' => 'numeric', 'cap' => 'none', 'ph' => '4152 3138 0000 0000']) . '
      ' . $f('bankClabe', 'CLABE interbancaria (18 dígitos)', ['max' => 30, 'mode' => 'numeric', 'cap' => 'none', 'ph' => '012 180 00000000000 0']) . '
      ' . $f('bankAccount', 'Número de cuenta', ['max' => 30, 'mode' => 'numeric', 'cap' => 'none']) . '
      ' . $f('bankNote', 'Nota', ['area' => true, 'max' => 200, 'ph' => 'Envía tu comprobante por WhatsApp.']) . '
      <div class="sm:col-span-2"><label class="field-label" for="c_color">Color de la tarjeta</label>
        <input id="c_color" type="color" name="color" value="' . self::e($c['color'] ?? '#4f46e5') . '" class="h-10 w-20 cursor-pointer rounded-lg border border-zinc-300 bg-white p-1 dark:border-zinc-700 dark:bg-zinc-900"></div>
      <fieldset class="sm:col-span-2"><legend class="field-label">Estilo de la tarjeta</legend>
        <div class="grid grid-cols-3 gap-2">' . $styles . '</div></fieldset>
    </div>
    <div class="flex flex-col gap-2 sm:flex-row"><button type="submit" class="btn btn-primary flex-1">Guardar tarjeta</button>
      ' . (!empty($c['name']) ? '<a href="/r/' . self::e($code) . '" target="_blank" rel="noopener" class="btn btn-secondary">Ver mi tarjeta</a>' : '') . '</div>
  </form>
  <script>
  (function () {
    var form = document.querySelector(\'[data-card-form]\');
    // Reduce la foto y la portada en el teléfono antes de subirlas (las fotos de celular pesan varios MB)
    function shrink(input, prev, max, keepInput) {
      input.addEventListener(\'change\', function () {
        var file = input.files[0]; if (!file) return;
        var img = new Image(), url = URL.createObjectURL(file);
        img.onload = function () {
          var s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          var cv = document.createElement(\'canvas\'); cv.width = Math.round(img.naturalWidth * s); cv.height = Math.round(img.naturalHeight * s);
          var ctx = cv.getContext(\'2d\'); ctx.fillStyle = \'#fff\'; ctx.fillRect(0, 0, cv.width, cv.height); ctx.drawImage(img, 0, 0, cv.width, cv.height);
          cv.toBlob(function (blob) {
            URL.revokeObjectURL(url); if (!blob) return;
            var dt = new DataTransfer(); dt.items.add(new File([blob], \'foto.jpg\', { type: \'image/jpeg\' })); input.files = dt.files;
            prev.innerHTML = \'\'; var p = new Image(); p.className = keepInput ? \'absolute inset-0 size-full object-cover\' : \'size-full object-cover\'; p.alt = \'\'; p.src = URL.createObjectURL(blob); prev.appendChild(p);
            if (keepInput) prev.appendChild(input);
          }, \'image/jpeg\', 0.85);
        };
        img.src = url;
      });
    }
    shrink(form.querySelector(\'[data-photo]\'), form.querySelector(\'[data-photo-preview]\'), 600, false);
    shrink(form.querySelector(\'[data-cover]\'), form.querySelector(\'[data-cover-preview]\'), 1400, true);
  })();
  </script>';
    }

    /** Editor del menú digital para el dueño del código (el mismo editor que usa el panel) */
    private static function menuEditorBlock(string $base, string $code, ?array $menu, string $editorV): string
    {
        $data = Util::jsonForScript(['menu' => $menu, 'code' => $code]);
        $cat = ($menu['mode'] ?? null) === 'catalogo';
        return '<p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">' . ($cat ? 'Al escanear tu código se abrirá tu catálogo con fotos y precios. Agrega categorías, secciones y productos, y marca lo que no esté disponible' : 'Al escanear tu código se abrirá tu menú con fotos y precios. Agrega turnos, secciones y platillos, y marca lo que se agote') . ': los cambios se ven al momento, sin volver a imprimir.</p>
    <div data-menu-editor><p class="py-10 text-center text-sm text-zinc-500">Cargando el editor…</p></div>
    <script type="application/json" id="menu-init">' . $data . '</script>
    <script src="/menu-editor.js?v=' . self::e($editorV) . '"></script>
    <script>
    (function () {
      var init = JSON.parse(document.getElementById(\'menu-init\').textContent);
      window.MenuEditor.mount(document.querySelector(\'[data-menu-editor]\'), {
        menu: init.menu, defaults: { name: \'\' }, saveUrl: \'' . $base . '/menu\', photoUrl: \'' . $base . '/menu/photo\', availUrl: \'' . $base . '/menu/disponible\',
        fromPhotoUrl: \'' . $base . '/menu/from-photo\', describeUrl: \'' . $base . '/menu/describe\',
        photoSrc: function (id) { return \'/m/\' + init.code + \'/\' + id; }, viewUrl: \'/r/\' + init.code, warnUnload: true,
      });
    })();
    </script>';
    }

    /** Formulario de la red Wi-Fi (lo usa el dueño del código) */
    private static function wifiForm(string $base, string $code, array $w): string
    {
        $sec = $w['security'] ?? 'WPA';
        $opts = '';
        foreach ([['WPA', 'WPA / WPA2 / WPA3 (la más común)'], ['WEP', 'WEP (antigua)'], ['nopass', 'Sin contraseña (red abierta)']] as [$v, $l]) $opts .= '<option value="' . $v . '" ' . ($sec === $v ? 'selected' : '') . '>' . $l . '</option>';
        return '<p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Al escanear tu código se abrirá una página con el nombre de tu red, un botón para copiar la contraseña y un código para conectar otro teléfono.</p>
  <form method="post" action="' . $base . '/wifi" data-busy="Guardando…" class="space-y-4">
    <div><label class="field-label" for="w_ssid">Nombre de la red (como aparece en el teléfono)</label>
      <input id="w_ssid" name="ssid" value="' . self::e($w['ssid'] ?? '') . '" required maxlength="32" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="Cafe_Aroma" class="field"></div>
    <div><label class="field-label" for="w_sec">Seguridad</label>
      <select id="w_sec" name="security" class="field">' . $opts . '</select></div>
    <div><label class="field-label" for="w_pw">Contraseña</label>
      <input id="w_pw" name="password" value="' . self::e($w['password'] ?? '') . '" maxlength="64" autocapitalize="none" autocorrect="off" spellcheck="false" class="field font-mono"></div>
    <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300"><input type="checkbox" name="hidden" value="1" class="accent-indigo-600" ' . (!empty($w['hidden']) && $w['hidden'] !== '0' ? 'checked' : '') . '> Es una red oculta (no aparece en la lista)</label>
    <div><label class="field-label" for="w_place">Nombre del negocio <span class="font-normal text-zinc-400">(opcional)</span></label>
      <input id="w_place" name="place" value="' . self::e($w['place'] ?? '') . '" maxlength="80" placeholder="Café Aroma" class="field"></div>
    <div><label class="field-label" for="w_note">Nota <span class="font-normal text-zinc-400">(opcional)</span></label>
      <input id="w_note" name="note" value="' . self::e($w['note'] ?? '') . '" maxlength="200" placeholder="Si no conecta, pide la contraseña nueva en caja." class="field"></div>
    <div class="flex flex-col gap-2 sm:flex-row"><button type="submit" class="btn btn-primary flex-1">Guardar Wi-Fi</button>
      ' . (!empty($w['ssid']) ? '<a href="/r/' . self::e($code) . '" target="_blank" rel="noopener" class="btn btn-secondary">Ver página</a>' : '') . '</div>
  </form>';
    }

    public static function edit(object $qr, array $o = []): string
    {
        $flash = $o['flash'] ?? ''; $error = $o['error'] ?? ''; $maxMb = $o['maxMb'] ?? 20; $tab = $o['tab'] ?? ''; $editorV = $o['editorV'] ?? '';
        $tabs = $o['tabs'] ?? ['enlace', 'archivo', 'tarjeta', 'menu', 'wifi']; $stats = $o['stats'] ?? null; $billing = $o['billing'] ?? null; $client = $o['client'] ?? null;
        $code = $qr->code;
        $base = '/editar/' . self::e($code);
        $card = $qr->card ? json_decode($qr->card, true) : null;
        $menu = $qr->menu ? json_decode($qr->menu, true) : null;
        $wifi = $qr->wifi ? json_decode($qr->wifi, true) : null;
        $own = ['file' => 'archivo', 'card' => 'tarjeta', 'menu' => 'menu', 'url' => 'enlace', 'wifi' => 'wifi'][$qr->kind] ?? null;
        $active = in_array($tab, $tabs, true) ? $tab : (in_array($own, $tabs, true) ? $own : ($tabs[0] ?? ''));
        $view = fn ($label) => '<a class="text-xs font-medium text-indigo-600 dark:text-indigo-400" href="/r/' . self::e($code) . '" target="_blank" rel="noopener">' . $label . '</a>';
        if ($qr->kind === 'wifi' && $wifi) {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-teal-100 text-teal-600 dark:bg-teal-950 dark:text-teal-300">' . self::i('wifi') . '</span>
      <div class="min-w-0"><p class="text-xs text-zinc-500">Ahora muestra tu red Wi-Fi</p><p class="truncate font-medium">' . self::e($wifi['ssid'] ?? '') . '</p>
      ' . $view('Ver página') . '</div>';
        } elseif ($qr->kind === 'menu' && $menu) {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300">' . self::i('book') . '</span>
      <div class="min-w-0"><p class="text-xs text-zinc-500">Ahora muestra tu menú digital</p><p class="truncate font-medium">' . self::e($menu['name'] ?? '') . '</p>
      ' . $view('Ver menú') . '</div>';
        } elseif ($qr->kind === 'card' && $card) {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300">' . self::i('idcard') . '</span>
      <div class="min-w-0"><p class="text-xs text-zinc-500">Ahora muestra tu tarjeta de presentación</p><p class="truncate font-medium">' . self::e($card['name'] ?? '') . '</p>
      ' . $view('Ver tarjeta') . '</div>';
        } elseif ($qr->kind === 'file' && $qr->file_name) {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300">' . self::i('file') . '</span>
      <div class="min-w-0"><p class="text-xs text-zinc-500">Ahora muestra</p><p class="truncate font-medium">' . self::e($qr->file_name) . '</p>
      <p class="text-xs text-zinc-500">' . self::fmtSize($qr->file_size ?: 0) . ' · <a class="font-medium text-indigo-600 dark:text-indigo-400" href="/f/' . self::e($code) . '/' . Util::encodeURIComponent($qr->file_name) . '" target="_blank" rel="noopener">Ver archivo</a></p></div>';
        } elseif ($qr->kind === 'url' && $qr->destination) {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">' . self::i('link') . '</span>
      <div class="min-w-0"><p class="text-xs text-zinc-500">Ahora lleva a</p><a class="block truncate font-medium text-indigo-600 dark:text-indigo-400" href="' . self::e($qr->destination) . '" target="_blank" rel="noopener noreferrer">' . self::e($qr->destination) . '</a></div>';
        } else {
            $current = '<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-zinc-200 text-zinc-500 dark:bg-zinc-800">' . self::i('qr') . '</span>
      <div><p class="font-medium">Todavía no tiene contenido</p><p class="text-xs text-zinc-500">Pon un enlace o sube un archivo.</p></div>';
        }
        $billingHtml = ($billing['key'] ?? null) === 'suspendido'
            ? '<div class="alert-error">' . self::i('pause') . '<span>Tu servicio está suspendido por falta de pago: al escanear el código se ve «Servicio suspendido». Comunícate con Skyzo para reactivarlo.</span></div>'
            : (($billing['key'] ?? null) === 'vencido' ? '<div class="alert-error">' . self::i('alert') . '<span>Tu pago venció el ' . self::e($billing['due']) . '. Comunícate con Skyzo para no perder el servicio.</span></div>' : '');
        if (!$tabs) {
            $tabsHtml = '<p class="text-sm text-zinc-600 dark:text-zinc-300">El contenido de este código lo administra Skyzo. Si necesitas cambiar algo, contáctanos.</p>';
        } else {
            $tabsHtml = '
    <p class="mb-3 text-sm font-semibold">' . (count($tabs) > 1 ? '¿Qué quieres que muestre tu código?' : 'Editar el contenido de tu código') . '</p>';
            if (count($tabs) > 1) {
                $tabsHtml .= '<nav class="flex flex-wrap gap-1 rounded-xl bg-zinc-100 p-1 text-sm font-medium sm:inline-flex dark:bg-zinc-800" aria-label="Tipo de contenido">';
                foreach ($tabs as $t) {
                    $tabsHtml .= '<a href="' . $base . '?tab=' . $t . '" class="flex-auto rounded-lg px-3 py-2 text-center whitespace-nowrap transition ' . ($active === $t
                        ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white') . '" ' . ($active === $t ? 'aria-current="page"' : '') . '>' . self::TAB_LABEL[$t] . '</a>';
                }
                $tabsHtml .= '
    </nav>';
            }
        }
        $content = '';
        if ($active === 'enlace') $content .= '<form method="post" action="' . $base . '/enlace" data-busy="Guardando…" class="space-y-3">
      <label class="field-label" for="url">Que lleve a un enlace</label>
      <div class="flex gap-2"><input id="url" name="url" inputmode="url" placeholder="https://…" value="' . ($qr->kind === 'url' ? self::e($qr->destination) : '') . '" required autocapitalize="none" autocorrect="off" spellcheck="false" class="field">
      <button type="submit" class="btn btn-primary shrink-0">Guardar</button></div>
    </form>';
        if ($active === 'archivo') $content .= '<form method="post" action="' . $base . '/archivo" enctype="multipart/form-data" data-busy="Subiendo…" class="space-y-3">
      <span class="field-label">Que muestre un archivo</span>
      <label class="dropzone" data-drop>
        <span class="text-indigo-500">' . self::i('upload', 'size-7') . '</span>
        <span data-drop-text class="font-medium text-zinc-700 dark:text-zinc-200">Toca para elegir o arrastra aquí</span>
        <span class="text-xs">PDF, JPG, PNG o WebP · máx. ' . $maxMb . ' MB</span>
        <input type="file" name="file" accept="application/pdf,image/png,image/jpeg,image/webp" required class="sr-only">
      </label>
      <button type="submit" class="btn btn-secondary w-full">' . self::i('upload') . ' Subir archivo</button>
    </form>';
        if ($active === 'tarjeta') {
            $last = fn ($k) => $k ? '/p/' . $code . '/' . basename($k) : '';
            $content .= '<p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Al escanear tu código se abrirá tu tarjeta de presentación, con un botón para guardar tu contacto en el teléfono.</p>
      ' . self::cardForm($base, $code, $card ?: [], $last($card['photoKey'] ?? null), $last($card['coverKey'] ?? null));
        }
        if ($active === 'menu') $content .= self::menuEditorBlock($base, $code, $menu, $editorV);
        if ($active === 'wifi') $content .= self::wifiForm($base, $code, $wifi ?: []);

        return self::appPage($qr->name . ' · Editar', '
    <div class="mb-6"><a href="/cliente" class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">' . self::i('arrow', 'size-4 rotate-180') . ' Mis códigos</a>
      <h1 class="mt-3 font-display text-[1.9rem] leading-tight font-[560] tracking-[-.015em] text-balance sm:text-[2.4rem]">' . self::e($qr->name) . '</h1>
      <p class="mt-1 font-mono text-sm text-zinc-500">' . self::e($code) . '</p></div>
    <div class="space-y-3">
      ' . ($qr->active ? '' : '<div class="alert-error">' . self::i('pause') . '<span>Este código está pausado por el administrador: al escanearlo no mostrará nada.</span></div>') . '
      ' . $billingHtml . '
      ' . self::okHtml(self::FLASH[$flash] ?? '') . self::errHtml($error) . '
    </div>
    <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[300px_minmax(0,1fr)] lg:items-start">
      <aside class="min-w-0 space-y-5 lg:sticky lg:top-24">
        <div class="card flex items-center gap-3 p-4">' . $current . '</div>
        ' . ($stats ? self::statsBlock($stats) : '') . '
      </aside>
      <section class="card min-w-0 p-5 sm:p-7">
    ' . $tabsHtml . '
    <div class="mt-5">
    ' . $content . '
    </div>
      </section>
    </div>', $client);
    }

    // ==================== Acceso único del cliente (/cliente) ====================
    public static function portalLogin(string $error = '', string $user = '', string $next = ''): string
    {
        return self::page('Mis códigos · Skyzo', '
    ' . self::heading('Entra a tus códigos', 'Con tu usuario y contraseña ves y editas todos los códigos de tu negocio.') . '
    <form method="post" action="/cliente" data-busy="Entrando…" class="space-y-4">
      ' . ($next ? '<input type="hidden" name="next" value="' . self::e($next) . '">' : '') . '
      <div><label class="field-label" for="pu">Usuario</label>
        <input id="pu" name="user" value="' . self::e($user) . '" required autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" class="field" ' . ($user ? '' : 'autofocus') . '></div>
      <div><label class="field-label">Contraseña</label>' . self::pwField('password', 'Tu contraseña', 'current-password', (bool) $user) . '</div>
      ' . self::errHtml($error) . '<button type="submit" class="btn btn-primary w-full py-2.5!">Entrar</button>
    </form>
    <p class="mt-5 text-center text-xs text-zinc-500">¿Todavía no tienes cuenta? Pídesela a Skyzo.</p>');
    }

    private const KIND_ES = ['url' => 'Enlace', 'file' => 'Archivo', 'card' => 'Tarjeta de presentación', 'menu' => 'Menú digital', 'wifi' => 'Wi-Fi', 'empty' => 'Sin contenido'];
    private const ST_TONE = ['al_corriente' => 'bg-emerald-50 text-emerald-800 ring-emerald-600/15 dark:bg-emerald-950/50 dark:text-emerald-300', 'por_vencer' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-950/50 dark:text-amber-300',
        'vencido' => 'bg-red-50 text-red-700 ring-red-600/15 dark:bg-red-950/50 dark:text-red-300', 'suspendido' => 'bg-red-600 text-white ring-red-600', 'pausado' => 'bg-zinc-100 text-zinc-600 ring-zinc-500/15 dark:bg-zinc-800 dark:text-zinc-300'];
    private const KIND_ICON = ['url' => 'link', 'file' => 'file', 'card' => 'idcard', 'menu' => 'book', 'wifi' => 'wifi', 'empty' => 'qr'];
    private const KIND_TONE = ['url' => 'bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300', 'file' => 'bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300',
        'card' => 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300', 'menu' => 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
        'wifi' => 'bg-teal-100 text-teal-600 dark:bg-teal-950 dark:text-teal-300', 'empty' => 'bg-zinc-200 text-zinc-500 dark:bg-zinc-800'];

    /** $d = [client, codes[], plans[], payments[], reports[], flash, error] */
    public static function portalHome(array $d): string
    {
        $n = fn ($v) => Util::nf($v ?? 0);
        $stats = (bool) array_filter($d['codes'], fn ($c) => $c['week'] !== null);
        $week = array_sum(array_map(fn ($c) => $c['week'] ?? 0, $d['codes']));
        $total = array_sum(array_map(fn ($c) => $c['total'] ?? 0, $d['codes']));
        $side = fn ($title, $html) => '<section class="card p-5"><h2 class="text-sm font-semibold">' . $title . '</h2><div class="mt-3">' . $html . '</div></section>';
        $kpis = '';
        if ($stats) {
            $kpis = '<div class="mb-6 grid grid-cols-3 gap-px overflow-hidden rounded-2xl bg-zinc-900/[.07] ring-1 ring-zinc-900/[.07] dark:bg-white/[.08] dark:ring-white/[.08]">';
            foreach ([['Lecturas esta semana', $week], ['Lecturas en total', $total], ['Códigos', count($d['codes'])]] as $i => [$l, $v]) {
                $kpis .= '<div class="p-4 sm:p-6 ' . ($i ? 'bg-white dark:bg-zinc-900' : 'bg-[#0c0c11] text-white') . '"><p class="text-xs ' . ($i ? 'text-zinc-500' : 'text-indigo-200/80') . '">' . $l . '</p><p class="mt-2 font-display text-[1.9rem] leading-none font-[560] tabular-nums sm:text-[2.6rem]">' . $n($v) . '</p></div>';
            }
            $kpis .= '</div>';
        }
        if ($d['codes']) {
            $codes = '<ul class="grid grid-cols-1 gap-4 sm:grid-cols-2">';
            foreach ($d['codes'] as $c) {
                $codes .= '<li class="card flex flex-col p-5">
            <div class="flex items-start gap-3"><span class="grid size-11 shrink-0 place-items-center rounded-xl ' . (self::KIND_TONE[$c['kind']] ?? self::KIND_TONE['empty']) . '">' . self::i(self::KIND_ICON[$c['kind']] ?? 'qr') . '</span>
              <div class="min-w-0 flex-1"><p class="line-clamp-2 leading-snug font-semibold break-words">' . self::e($c['name']) . '</p><p class="mt-0.5 text-xs text-zinc-500">' . self::e($c['label'] ?: (self::KIND_ES[$c['kind']] ?? '')) . '</p></div></div>
            ' . ($c['week'] !== null ? '<p class="mt-4 text-sm text-zinc-600 dark:text-zinc-300"><b class="font-display text-[1.6rem] font-[560] text-zinc-900 tabular-nums dark:text-white">' . $n($c['week']) . '</b> lecturas esta semana <span class="text-zinc-400">· ' . $n($c['total']) . ' en total</span></p>' : '') . '
            <div class="mt-4 flex gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">' . ($c['editable'] ? '<a href="/editar/' . self::e($c['code']) . '" class="btn btn-primary btn-sm flex-1">' . self::i('arrow', 'size-4') . ($c['kind'] === 'empty' ? 'Configurar' : 'Editar') . '</a>' : '<span class="flex-1 self-center text-xs text-zinc-500">Lo administra Skyzo</span>') . '
              ' . ($c['kind'] !== 'empty' ? '<a href="/r/' . self::e($c['code']) . '" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Ver</a>' : '') . '</div></li>';
            }
            $codes .= '</ul>';
        } else {
            $codes = '<p class="card p-6 text-sm text-zinc-600 dark:text-zinc-300">Todavía no tienes códigos asignados.</p>';
        }
        $aside = '';
        if ($d['plans']) {
            $h = '<div class="space-y-2.5">';
            foreach ($d['plans'] as $p) {
                $h .= '<div class="rounded-xl p-3.5 ring-1 ring-inset ' . self::ST_TONE[$p['statusKey']] . '">
            <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-semibold">' . self::e($p['name']) . '</p><span class="text-[11px] font-semibold tracking-wide uppercase">' . self::e($p['statusLabel']) . '</span></div>
            <p class="mt-1 text-sm opacity-90">' . self::e($p['period']) . ' · ' . self::e($p['amount']) . ($p['due'] ? '<br>Próximo pago: <b>' . self::e($p['due']) . '</b>' : '') . '</p></div>';
            }
            $aside .= $side('Tu plan', $h . '</div>');
        }
        if (!empty($d['reports'])) {
            $h = '<p class="mb-3 text-xs text-zinc-500">Lecturas de todos tus códigos, con gráficas. Se puede guardar como PDF.</p><div class="flex flex-wrap gap-2">';
            foreach ($d['reports'] as $r) $h .= '<a href="' . self::e($r['url']) . '" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">' . self::i('chart', 'size-4') . self::e($r['label']) . '</a>';
            $aside .= $side('Reporte mensual', $h . '</div>');
        }
        if ($d['payments']) {
            $h = '<ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">';
            foreach ($d['payments'] as $p) $h .= '<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">' . self::e($p['date']) . '</span> <span class="text-zinc-500">· ' . self::e($p['concept']) . '</span></span><span class="shrink-0 font-semibold tabular-nums">' . self::e($p['amount']) . '</span></li>';
            $aside .= $side('Mis pagos (' . count($d['payments']) . ')', $h . '</ul>');
        }
        if ((int) ($d['client']->portal_pw_change ?? 1) !== 0) {
            $aside .= $side('Mi contraseña', '<details class="group"><summary class="flex cursor-pointer list-none items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">' . self::i('key', 'size-4') . ' Cambiar mi contraseña</summary>
          <form method="post" action="/cliente/contrasena" data-busy="Guardando…" class="mt-4 space-y-3">
            ' . self::pwField('password', 'Nueva contraseña (mínimo 8 caracteres)', 'new-password') . '
            <button type="submit" class="btn btn-secondary w-full">Cambiar contraseña</button>
          </form></details>');
        }
        return self::appPage($d['client']->name . ' · Skyzo', '
    <div class="mb-6 sm:mb-8"><p class="text-sm text-zinc-500">Mis códigos</p><h1 class="font-display text-[2rem] leading-tight font-[560] tracking-[-.02em] text-balance sm:text-[2.6rem]">' . self::e($d['client']->name) . '</h1></div>
    <div class="mb-5 space-y-3 empty:hidden">' . self::okHtml($d['flash'] ?? '') . self::errHtml($d['error'] ?? '') . '</div>
    ' . $kpis . '
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
      <section class="min-w-0">
        <h2 class="mb-3 text-sm font-semibold">Tus códigos</h2>
        ' . $codes . '
      </section>
      <aside class="min-w-0 space-y-4 lg:sticky lg:top-24">
        ' . $aside . '
      </aside>
    </div>', $d['client']);
    }
}
