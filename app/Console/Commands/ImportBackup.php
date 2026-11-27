<?php

namespace App\Console\Commands;

use App\Support\Importer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Restaura un respaldo del panel (.json.gz): el que descargas en «Respaldos». */
class ImportBackup extends Command
{
    protected $signature = 'qr:import-backup {file : Archivo respaldo-qr-AAAA-MM-DD.json.gz} {--force : No pedir confirmación}';
    protected $description = 'Importa un respaldo del panel (.json.gz) a MySQL. Reemplaza lo que haya en esas tablas.';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (!is_file($file)) { $this->error("No encuentro el archivo {$file}"); return 1; }
        $raw = @gzdecode(file_get_contents($file));
        if ($raw === false) $raw = file_get_contents($file);   // también acepta el JSON sin comprimir
        $data = json_decode($raw, true);
        if (($data['app'] ?? null) !== 'qr-dinamicos' || !is_array($data['tables'] ?? null)) { $this->error('Este archivo no es un respaldo del panel de QR.'); return 1; }
        $tables = array_values(array_filter(array_keys($data['tables']), fn ($t) => in_array($t, Importer::TABLES, true)));
        $this->line("Respaldo del {$data['created']}: " . implode(', ', $tables));
        if (!$this->option('force') && !$this->confirm('Se borrará lo que haya ahora en esas tablas de MySQL. ¿Continuar?')) return 1;
        DB::transaction(function () use ($data, $tables) {
            Importer::truncate($tables);
            foreach ($tables as $t) $this->line(sprintf('  %-16s %6d registros', $t, Importer::table($t, $data['tables'][$t])));
        });
        Importer::fixSequences();
        $this->info('Listo. Los archivos (PDF, fotos) no van en el respaldo: se quedan en storage/app/qr.');
        return 0;
    }
}
