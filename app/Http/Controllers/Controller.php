<?php

namespace App\Http\Controllers;

use App\Support\Util;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Cuerpo JSON de la petición como arreglo (si no es JSON válido, la petición se responde con «Petición inválida») */
    protected function body(Request $req): array
    {
        $raw = $req->getContent();
        if ($raw === '' || $raw === null) return [];
        $v = json_decode($raw, true);
        if (!is_array($v)) throw new \InvalidArgumentException('JSON inválido');
        return $v;
    }

    /** Lista de códigos válidos y sin repetir */
    protected function validCodes($v, int $max = 500): array
    {
        $out = [];
        foreach (is_array($v) ? $v : [] as $c) if (is_string($c) && preg_match(Util::CODE_RE, $c)) $out[$c] = true;
        return array_slice(array_keys($out), 0, $max);
    }
}
