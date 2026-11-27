<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Copia las filas de un respaldo a MySQL, conservando ids y el orden de los códigos. */
class Importer
{
    public const TABLES = ['clients', 'plans', 'qrs', 'trash', 'payments', 'history', 'scans', 'designs', 'inventory_items', 'inventory_moves', 'activity',
        'login_attempts'];

    /**
     * @param iterable $rows filas como arreglos asociativos (con _rowid opcional)
     * @return int filas importadas
     */
    public static function table(string $table, iterable $rows): int
    {
        $cols = array_flip(Schema::getColumnListing($table));
        $n = 0;
        $batch = [];
        $flush = function () use (&$batch, $table) {
            if ($batch) DB::table($table)->insert($batch);
            $batch = [];
        };
        foreach ($rows as $r) {
            $r = (array) $r;
            if ($table === 'qrs') {
                $rid = $r['_rowid'] ?? $r['rowid'] ?? null;
                if (is_numeric($rid)) $r['seq'] = (int) $rid;
            }
            unset($r['_rowid'], $r['rowid']);
            $r = array_intersect_key($r, $cols);
            // MySQL no acepta textos vacíos en columnas numéricas
            foreach ($r as $k => $v) if (is_bool($v)) $r[$k] = $v ? 1 : 0;
            $batch[] = $r;
            $n++;
            if (count($batch) >= 200) $flush();
        }
        $flush();
        return $n;
    }

    /** Vacía las tablas que se van a importar (en una sola operación) */
    public static function truncate(array $tables): void
    {
        Schema::disableForeignKeyConstraints();
        foreach ($tables as $t) DB::table($t)->delete();   // delete (no truncate): así cabe dentro de una transacción
        Schema::enableForeignKeyConstraints();
    }

    /** Arregla el contador AUTO_INCREMENT de qrs.seq después de importar */
    public static function fixSequences(): void
    {
        $max = (int) DB::table('qrs')->max('seq');
        DB::statement('ALTER TABLE qrs AUTO_INCREMENT = ' . ($max + 1));
    }
}
