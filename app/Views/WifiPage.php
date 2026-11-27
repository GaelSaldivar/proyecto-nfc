<?php

namespace App\Views;

use App\Support\Util;
use App\Support\Wifi;

/** Página pública del código «Wi-Fi»: nombre de la red, botón para copiar la contraseña y QR directo para otro teléfono. */
class WifiPage
{
    private const I = [
        'wifi' => 'M8.288 15.038a5.25 5.25 0 0 1 7.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 0 1 1.06 0Z',
        'copy' => 'M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75',
        'qr' => 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z',
    ];

    private static function i(string $n, string $cls = 'size-5'): string
    {
        return '<svg class="' . $cls . '" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . self::I[$n] . '"/></svg>';
    }

    public static function render(array $w): string
    {
        $e = fn ($s) => Util::esc($s);
        $open = ($w['security'] ?? 'WPA') === 'nopass';
        $data = Util::jsonForScript(['s' => Wifi::string($w)]);
        $step = fn ($n, $t) => '<li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-(--c)/12 text-xs font-bold text-(--c)">' . $n . '</span><span class="min-w-0">' . $t . '</span></li>';
        $place = !empty($w['place']) ? ' · ' . $e($w['place']) : '';
        $ssid = $e($w['ssid']);
        $qrV = $e(config('qr.vendor.qrcode'));
        $body = $open
            ? '<p class="flex items-center gap-2 text-[15px] font-semibold">' . self::i('wifi', 'size-5 text-(--c)') . 'Red abierta: no necesita contraseña</p>
      <p class="mt-1 text-sm text-zinc-500 [overflow-wrap:anywhere]">Abre Ajustes → Wi-Fi y elige «' . $ssid . '».</p>'
            : '<p class="text-xs font-semibold tracking-[.14em] text-zinc-400 uppercase">Contraseña</p>
      <div class="mt-2 flex items-center gap-2 rounded-2xl bg-zinc-100 px-4 py-3.5">
        <span data-pw class="min-w-0 flex-1 font-mono text-[1.35rem] font-semibold tracking-wide break-all">' . $e($w['password']) . '</span>
      </div>
      <button type="button" data-copy="' . $e($w['password']) . '" class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl bg-(--c) px-4 py-3.5 text-[15px] font-bold text-white shadow-lg shadow-black/10 transition active:scale-[.98]">' . self::i('copy') . 'Copiar contraseña</button>
      <ol class="mt-5 space-y-2.5 text-[14px] text-zinc-600 [overflow-wrap:anywhere]">
        ' . $step(1, 'Toca <b>Copiar contraseña</b>.') . '
        ' . $step(2, 'Abre <b>Ajustes → Wi-Fi</b> y elige <b>' . $ssid . '</b>.') . '
        ' . $step(3, 'Mantén presionado el campo de contraseña y toca <b>Pegar</b>.') . '
      </ol>';
        return '<!doctype html><html lang="es"><head>' . Html::head() . '
<title>Wi-Fi' . $place . '</title><meta name="theme-color" content="#0b1215">
</head>
<body class="min-h-dvh bg-[#f4f6f6] text-zinc-900" style="--c:' . $e($w['color'] ?? '#0f766e') . '">
<main class="mx-auto w-full max-w-md pb-12">
  <header class="relative overflow-hidden bg-[#0b1215] px-6 pt-10 pb-24 text-white sm:mt-4 sm:rounded-[2rem]">
    <div class="pointer-events-none absolute -top-24 -right-20 size-72 rounded-full bg-(--c) opacity-50 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-32 -left-16 size-64 rounded-full bg-(--c) opacity-25 blur-3xl"></div>
    <span class="relative grid size-14 place-items-center rounded-2xl bg-white/10 ring-1 ring-white/20 backdrop-blur">' . self::i('wifi', 'size-8') . '</span>
    <p class="relative mt-6 text-[11px] font-semibold tracking-[.3em] text-white/60 uppercase">Red Wi-Fi' . $place . '</p>
    <h1 class="relative mt-2 text-[2.1rem] leading-[1.05] font-extrabold tracking-[-.02em] [overflow-wrap:anywhere]">' . $ssid . '</h1>
    ' . (!empty($w['hidden']) ? '<p class="relative mt-2 text-sm text-white/70">Es una red oculta: escribe el nombre tal cual al agregarla.</p>' : '') . '
  </header>

  <section class="relative z-10 mx-4 -mt-16 rounded-[1.75rem] bg-white p-5 shadow-[0_24px_60px_-24px_rgb(0_0_0/.35)] ring-1 ring-black/[.04]">
    ' . $body . '
  </section>

  <section class="mx-4 mt-4 rounded-[1.75rem] bg-white p-5 ring-1 ring-black/[.05]">
    <button type="button" data-show-qr class="flex w-full items-center gap-3 text-left">
      <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-(--c)/10 text-(--c)">' . self::i('qr', 'size-6') . '</span>
      <span class="min-w-0 flex-1"><span class="block text-[15px] font-semibold">Conectar otro teléfono</span><span class="block text-sm text-zinc-500">Muestra un código: con la cámara se conecta solo.</span></span>
    </button>
    <div data-qr hidden class="mt-4 rounded-2xl bg-white p-3 ring-1 ring-zinc-200"><div data-qr-box class="mx-auto aspect-square w-full max-w-64"></div>
      <p class="mt-2 text-center text-xs text-zinc-500">Apunta la cámara del otro teléfono a este código y toca «Conectarse».</p></div>
  </section>
  ' . (!empty($w['note']) ? '<p class="mx-4 mt-4 rounded-2xl bg-white px-4 py-3.5 text-sm text-zinc-600 ring-1 ring-black/[.05]">' . $e($w['note']) . '</p>' : '') . '
  <footer class="px-6 pt-10 text-center text-xs text-zinc-400"><a href="https://skyzotecnology.online/" target="_blank" rel="noopener">Hecho con <b>Skyzo</b></a></footer>
</main>
<p data-toast hidden class="fixed bottom-6 left-1/2 z-40 -translate-x-1/2 rounded-full bg-zinc-900 px-4 py-2 text-sm text-white shadow-lg">Contraseña copiada</p>
<script type="application/json" id="wifi-data">' . $data . '</script>
<script src="/vendor/qrcode.js?v=' . $qrV . '"></script>
<script>
(function () {
  var D = JSON.parse(document.getElementById(\'wifi-data\').textContent);
  var toast = document.querySelector(\'[data-toast]\');
  document.querySelectorAll(\'[data-copy]\').forEach(function (b) {
    b.addEventListener(\'click\', async function () {
      var t = b.dataset.copy, ok = false;
      try { await navigator.clipboard.writeText(t); ok = true; } catch (e) {
        var r = document.createRange(), el = document.querySelector(\'[data-pw]\'); r.selectNodeContents(el);
        var s = getSelection(); s.removeAllRanges(); s.addRange(r); try { ok = document.execCommand(\'copy\'); } catch (x) {}
      }
      toast.textContent = ok ? \'Contraseña copiada: ahora pégala en Ajustes → Wi-Fi\' : \'Mantén presionada la contraseña para copiarla\';
      toast.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(function () { toast.hidden = true; }, 3200);
    });
  });
  var shown = false;
  document.querySelector(\'[data-show-qr]\').addEventListener(\'click\', function () {
    var box = document.querySelector(\'[data-qr]\'); box.hidden = !box.hidden;
    if (shown || box.hidden || !window.qrcode) return; shown = true;
    var q = qrcode(0, \'M\'); q.addData(D.s); q.make();
    var n = q.getModuleCount(), m = 2, s = n + m * 2, p = \'\';
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) p += \'M\' + (c + m) + \' \' + (r + m) + \'h1v1h-1z\';
    document.querySelector(\'[data-qr-box]\').innerHTML = \'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 \' + s + \' \' + s + \'" shape-rendering="crispEdges" class="size-full" role="img" aria-label="Código para conectarse a la red"><rect width="\' + s + \'" height="\' + s + \'" fill="#fff"/><path d="\' + p + \'" fill="#000"/></svg>\';
  });
})();
</script>
</body></html>';
    }
}
