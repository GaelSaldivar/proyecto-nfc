<?php

namespace App\Support;

/**
 * Generador de PDF mínimo (sin librerías): texto con Helvetica, rectángulos, líneas y colores.
 * Coordenadas desde la esquina superior izquierda, en puntos (A4 = 595 × 842).
 */
class Pdf
{
    private const W_REG = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const W_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
    private const WIN = ['€' => 0x80, '‚' => 0x82, '„' => 0x84, '…' => 0x85, '‘' => 0x91, '’' => 0x92, '“' => 0x93, '”' => 0x94, '•' => 0x95, '–' => 0x96, '—' => 0x97];
    private const EXTRA_W = ['€' => 556, '…' => 1000, '‘' => 222, '’' => 222, '“' => 333, '”' => 333, '•' => 350, '–' => 556, '—' => 1000, '·' => 278, '×' => 584, '¿' => 611, '¡' => 333, 'º' => 365, 'ª' => 370];

    public float $width;
    public float $height;
    private string $title;
    private array $pages = [];
    private int $cur = -1;

    public function __construct(float $width = 595.28, float $height = 841.89, string $title = '')
    {
        $this->width = $width;
        $this->height = $height;
        $this->title = $title;
    }

    private static function charW(string $ch, bool $bold): int
    {
        $c = mb_ord($ch);
        if ($c >= 32 && $c <= 126) return ($bold ? self::W_BOLD : self::W_REG)[$c - 32];
        if (isset(self::EXTRA_W[$ch])) return self::EXTRA_W[$ch];
        $base = mb_substr(class_exists(\Normalizer::class) ? (\Normalizer::normalize($ch, \Normalizer::FORM_D) ?: $ch) : $ch, 0, 1);
        $b = mb_ord($base);
        return $b >= 32 && $b <= 126 ? ($bold ? self::W_BOLD : self::W_REG)[$b - 32] : 556;
    }

    public static function textWidth($s, float $size, bool $bold = false): float
    {
        $w = 0;
        foreach (mb_str_split((string) $s) as $ch) $w += self::charW($ch, $bold);
        return $w * $size / 1000;
    }

    private static function str($s): string
    {
        $out = '(';
        foreach (mb_str_split((string) $s) as $ch) {
            $c = mb_ord($ch);
            if ($c > 255) $c = self::WIN[$ch] ?? 63;
            elseif ($c >= 0x80 && $c < 0xa0) $c = 63;
            if ($c === 40 || $c === 41 || $c === 92) $out .= '\\' . chr($c);
            elseif ($c < 32 || $c > 126) $out .= '\\' . str_pad(decoct($c), 3, '0', STR_PAD_LEFT);
            else $out .= chr($c);
        }
        return $out . ')';
    }

    private static function n2(float $v): string
    {
        $r = round($v, 2);
        if ($r == 0) return '0';
        return rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.');
    }

    private static function rgb(string $hex): string
    {
        $h = ltrim($hex, '#');
        return implode(' ', array_map(fn ($i) => self::n2(hexdec(substr($h, $i, 2)) / 255), [0, 2, 4]));
    }

    private function Y(float $y): string { return self::n2($this->height - $y); }
    private function op(string $s): void { $this->pages[$this->cur][] = $s; }

    public function addPage(): self
    {
        $this->pages[] = [];
        $this->cur = count($this->pages) - 1;
        return $this;
    }

    public function fill(string $hex): self { $this->op(self::rgb($hex) . ' rg'); return $this; }
    public function stroke(string $hex, float $w = 1): self { $this->op(self::rgb($hex) . ' RG ' . self::n2($w) . ' w'); return $this; }

    public function rect(float $x, float $y, float $w, float $h, array $o = []): self
    {
        $fill = $o['fill'] ?? null;
        $stroke = $o['stroke'] ?? null;
        $r = $o['r'] ?? 0;
        if ($fill) $this->fill($fill);
        if ($stroke) $this->stroke($stroke, 0.8);
        $r = min($r, $w / 2, $h / 2);
        $n = fn ($v) => self::n2($v);
        if ($r > 0) {
            $k = $r * 0.5523; $x2 = $x + $w; $y2 = $y + $h;
            $this->op("{$n($x + $r)} {$this->Y($y)} m {$n($x2 - $r)} {$this->Y($y)} l {$n($x2 - $r + $k)} {$this->Y($y)} {$n($x2)} {$this->Y($y + $r - $k)} {$n($x2)} {$this->Y($y + $r)} c"
                . " {$n($x2)} {$this->Y($y2 - $r)} l {$n($x2)} {$this->Y($y2 - $r + $k)} {$n($x2 - $r + $k)} {$this->Y($y2)} {$n($x2 - $r)} {$this->Y($y2)} c"
                . " {$n($x + $r)} {$this->Y($y2)} l {$n($x + $r - $k)} {$this->Y($y2)} {$n($x)} {$this->Y($y2 - $r + $k)} {$n($x)} {$this->Y($y2 - $r)} c"
                . " {$n($x)} {$this->Y($y + $r)} l {$n($x)} {$this->Y($y + $r - $k)} {$n($x + $r - $k)} {$this->Y($y)} {$n($x + $r)} {$this->Y($y)} c h");
        } else {
            $this->op("{$n($x)} {$this->Y($y + $h)} {$n($w)} {$n($h)} re");
        }
        $this->op($fill && $stroke ? 'B' : ($fill ? 'f' : 'S'));
        return $this;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $hex = '#e4e4e7', float $w = 0.8): self
    {
        $this->stroke($hex, $w);
        $this->op(self::n2($x1) . ' ' . $this->Y($y1) . ' m ' . self::n2($x2) . ' ' . $this->Y($y2) . ' l S');
        return $this;
    }

    /** y = línea base del texto */
    public function text($s, float $x, float $y, array $o = []): self
    {
        $s = (string) $s;
        $size = $o['size'] ?? 10; $bold = $o['bold'] ?? false; $color = $o['color'] ?? '#18181b'; $align = $o['align'] ?? 'left'; $spacing = $o['spacing'] ?? 0;
        $w = self::textWidth($s, $size, $bold) + $spacing * max(0, mb_strlen($s) - 1);
        $tx = $align === 'right' ? $x - $w : ($align === 'center' ? $x - $w / 2 : $x);
        $this->op('BT ' . self::rgb($color) . ' rg /' . ($bold ? 'F2' : 'F1') . ' ' . self::n2($size) . ' Tf ' . self::n2($spacing) . ' Tc ' . self::n2($tx) . ' ' . $this->Y($y) . ' Td ' . self::str($s) . ' Tj ET');
        return $this;
    }

    /** Recorta el texto con «…» para que quepa en el ancho */
    public function fit($s, float $size, float $maxW, bool $bold = false): string
    {
        $s = (string) $s;
        if (self::textWidth($s, $size, $bold) <= $maxW) return $s;
        $chars = mb_str_split($s);
        while ($chars && self::textWidth(implode('', $chars) . '…', $size, $bold) > $maxW) array_pop($chars);
        return rtrim(implode('', $chars)) . '…';
    }

    public function output(): string
    {
        $objs = [];
        $add = function (string $body) use (&$objs) { $objs[] = $body; return count($objs); };
        $catalog = $add('');
        $pagesId = $add('');
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $kids = [];
        foreach ($this->pages as $p) {
            $content = implode("\n", $p);
            $cid = $add('<< /Length ' . strlen($content) . " >>\nstream\n{$content}\nendstream");
            $kids[] = $add("<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 " . self::n2($this->width) . ' ' . self::n2($this->height) . "] /Resources << /Font << /F1 {$f1} 0 R /F2 {$f2} 0 R >> >> /Contents {$cid} 0 R >>");
        }
        $objs[$catalog - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $objs[$pagesId - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(fn ($k) => "{$k} 0 R", $kids)) . '] /Count ' . count($kids) . ' >>';
        $info = $add('<< /Title ' . self::str($this->title) . ' /Producer (Skyzo) >>');
        $out = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n" . implode('', array_map(fn ($o) => str_pad((string) $o, 10, '0', STR_PAD_LEFT) . " 00000 n \n", $offsets));
        $out .= 'trailer' . "\n<< /Size " . (count($objs) + 1) . " /Root {$catalog} 0 R /Info {$info} 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        return $out;
    }
}
