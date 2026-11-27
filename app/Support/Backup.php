<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Respaldo de la base de datos: todas las tablas importantes en un JSON comprimido (gzip)
 * ({"app":"qr-dinamicos","version":1,…}). Se guarda en el almacén de archivos
 * (bk/<id>/0) y se conservan los últimos 12. Las fotos y archivos no van dentro.
 * Para restaurar uno: php artisan qr:import-backup respaldo.json.gz
 */
class Backup
{
    public const TABLES = ['clients', 'plans', 'qrs', 'trash', 'payments', 'history', 'scans', 'designs', 'inventory_items', 'inventory_moves', 'activity'];
    // columna por la que se recorre cada tabla (y que se guarda como _rowid cuando es numérica)
    public const ORDER = ['clients' => 'id', 'plans' => 'id', 'qrs' => 'seq', 'trash' => 'code', 'payments' => 'id', 'history' => 'id', 'scans' => 'id',
        'designs' => 'id', 'inventory_items' => 'id', 'inventory_moves' => 'id', 'activity' => 'id'];
    private const KEEP = 12;

    public static function make(bool $auto = false): array
    {
        $at = Util::now();
        $id = substr($at, 0, 10) . '-' . bin2hex(random_bytes(4));
        $tmp = tempnam(sys_get_temp_dir(), 'qrbk');
        $gz = gzopen($tmp, 'wb6');
        $rows = 0;
        gzwrite($gz, '{"app":"qr-dinamicos","version":1,"created":"' . $at . '","tables":{');
        foreach (self::TABLES as $ti => $t) {
            gzwrite($gz, ($ti ? ',' : '') . '"' . $t . '":[');
            $col = self::ORDER[$t];
            $numeric = $col === 'seq' || in_array($t, ['history', 'scans', 'inventory_moves', 'activity'], true);
            $last = null;
            $first = true;
            while (true) {
                $q = DB::table($t)->orderBy($col)->limit(1000);
                if ($last !== null) $q->where($col, '>', $last);
                $chunk = $q->get();
                if ($chunk->isEmpty()) break;
                $parts = [];
                foreach ($chunk as $r) {
                    $r = (array) $r;
                    if ($t === 'qrs') { $r = ['_rowid' => $r['seq']] + $r; unset($r['seq']); }
                    elseif ($numeric) $r = ['_rowid' => $r[$col]] + $r;
                    $parts[] = Util::json($r);
                }
                gzwrite($gz, ($first ? '' : ',') . implode(',', $parts));
                $first = false;
                $rows += $chunk->count();
                $lastRow = (array) $chunk->last();
                $last = $lastRow[$col];
                if ($chunk->count() < 1000) break;
            }
            gzwrite($gz, ']');
        }
        gzwrite($gz, '}}');
        gzclose($gz);
        $bytes = filesize($tmp);
        Files::put("bk/{$id}/0", file_get_contents($tmp), ['type' => 'application/gzip']);
        @unlink($tmp);
        DB::table('backups')->insert(['id' => $id, 'at' => $at, 'bytes' => $bytes, 'parts' => 1, 'rows' => $rows, 'auto' => $auto ? 1 : 0]);
        foreach (DB::table('backups')->orderByDesc('at')->offset(self::KEEP)->limit(1000)->get() as $old) self::delete($old);
        return ['id' => $id, 'at' => $at, 'bytes' => $bytes, 'parts' => 1, 'rows' => $rows];
    }

    public static function delete(object $b): void
    {
        for ($p = 0; $p < max(1, (int) $b->parts); $p++) Files::delete("bk/{$b->id}/{$p}");
        DB::table('backups')->where('id', $b->id)->delete();
    }

    /** Rutas de las partes del respaldo (se descargan unidas) */
    public static function partPaths(object $b): array
    {
        $out = [];
        for ($p = 0; $p < max(1, (int) $b->parts); $p++) {
            $path = Files::absolutePath("bk/{$b->id}/{$p}");
            if (!$path) throw new \RuntimeException('Falta una parte del respaldo');
            $out[] = $path;
        }
        return $out;
    }
}
