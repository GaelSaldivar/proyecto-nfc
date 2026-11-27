<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Tarea diaria (3:00 de Torreón) y resumen de la semana para el panel. */
class Tasks
{
    public static function daily(): void
    {
        try {
            $limit = Util::isoAgo(Qr::TRASH_DAYS);
            $codes = DB::table('trash')->where('deleted_at', '<', $limit)->pluck('code')->all();
            if ($codes) {
                $n = Qr::purgeTrash($codes);
                Activity::log(null, 'sistema', 'borrado', null, "Papelera: {$n} código(s) con más de " . Qr::TRASH_DAYS . ' días se borraron para siempre');
            }
        } catch (\Throwable $e) { Log::error('papelera: ' . $e->getMessage()); }
        try {
            DB::table('activity')->where('at', '<', Util::isoAgo(Activity::DAYS))->delete();
            DB::statement('DELETE h FROM history h JOIN (SELECT id FROM (SELECT id, ROW_NUMBER() OVER (PARTITION BY code ORDER BY id DESC) AS rn FROM history) x WHERE x.rn > 100) d ON d.id = h.id');
            $old = substr(Util::isoAgo(2), 0, 10);
            DB::statement("DELETE FROM login_attempts WHERE ip LIKE 'mphoto:%' AND RIGHT(ip, 10) < ?", [$old]);
            // bloqueos que vencieron hace más de un día
            DB::table('login_attempts')->where('until', '>', 0)->where('until', '<', Util::ms() - 86400000)->delete();
            DB::table('stored_files')->where('key', 'like', 'bk/%')->whereNotIn(DB::raw("SUBSTRING_INDEX(SUBSTRING(`key`, 4), '/', 1)"), DB::table('backups')->select('id'))->get()
                ->each(fn ($f) => Files::delete($f->key));
        } catch (\Throwable $e) { Log::error('limpieza: ' . $e->getMessage()); }
        // Ninguna contraseña legible en la base
        try {
            DB::table('qrs')->whereNotNull('edit_pw')->update(['edit_pw' => null]);
            $rows = DB::table('clients')->whereNotNull('portal_pw')->where('portal_pw', 'not like', 'enc$%')->where('portal_pw', 'not like', 'pbkdf2$%')->get(['id', 'portal_pw']);
            foreach ($rows as $r) DB::table('clients')->where('id', $r->id)->where('portal_pw', $r->portal_pw)->update(['portal_pw' => Crypto::sealPw($r->portal_pw)]);
        } catch (\Throwable $e) { Log::error('contraseñas: ' . $e->getMessage()); }
        try {
            $last = DB::table('backups')->where('auto', 1)->max('at');
            if (!$last || Util::ms() - Util::parseIso($last) > 6.5 * 86400000) {
                $b = Backup::make(true);
                Activity::log(null, 'sistema', 'respaldo', null, "Respaldo semanal automático ({$b['rows']} registros)");
            }
        } catch (\Throwable $e) {
            Log::error('respaldo: ' . $e->getMessage());
            $msg = str_replace(['<', '>', '&'], '', $e->getMessage());
            Activity::log(null, 'sistema', 'respaldo', null, "Falló el respaldo semanal: {$msg}");
        }
    }

    /** Planes con su cliente y su estado */
    public static function plansWithInfo(): array
    {
        $rows = DB::select('SELECT p.*, c.name AS client_name, c.whatsapp AS client_whatsapp FROM plans p LEFT JOIN clients c ON c.id = p.client_id ORDER BY p.next_due');
        foreach ($rows as $p) $p->st = Billing::status($p);
        return $rows;
    }

    /** Resumen de la semana: lo usa el panel para «clientes en riesgo», cobros próximos, vencidos e inventario bajo */
    public static function weeklySummary(): array
    {
        $w1 = Util::isoAgo(7); $w2 = Util::isoAgo(14); $m1 = Util::isoAgo(30);
        $tw = DB::table('scans')->where('at', '>=', $w1)->count();
        $lw = DB::table('scans')->where('at', '>=', $w2)->where('at', '<', $w1)->count();
        $nc = DB::table('clients')->where('created_at', '>=', $w1)->count();
        $nq = DB::table('qrs')->where('created_at', '>=', $w1)->count();
        $growth = DB::select('SELECT s.code, q.name, c.name AS client, CAST(SUM(s.at >= ?) AS SIGNED) AS a, CAST(SUM(s.at < ?) AS SIGNED) AS b FROM scans s JOIN qrs q ON q.code = s.code
            LEFT JOIN clients c ON c.id = q.client_id WHERE s.at >= ? GROUP BY s.code, q.name, c.name HAVING a > b ORDER BY a - b DESC LIMIT 5', [$w1, $w1, $w2]);
        // En riesgo: códigos de un cliente o con plan, con contenido, que llevan 30 días sin una sola lectura
        $risk = DB::select("SELECT q.code, q.name, q.kind, q.client_id, c.name AS client, q.last_scan_at FROM qrs q LEFT JOIN clients c ON c.id = q.client_id
            WHERE (q.client_id IS NOT NULL OR q.plan_id IS NOT NULL) AND q.kind != 'empty' AND q.active = 1 AND q.created_at < ?
              AND NOT EXISTS (SELECT 1 FROM scans s WHERE s.code = q.code AND s.at >= ?) ORDER BY c.name, q.name LIMIT 60", [$m1, $m1]);
        $plans = array_values(array_filter(self::plansWithInfo(), fn ($p) => $p->active));
        $low = DB::select('SELECT i.name, i.min_stock, CAST(COALESCE(SUM(m.qty), 0) AS SIGNED) AS stock FROM inventory_items i LEFT JOIN inventory_moves m ON m.item_id = i.id
            GROUP BY i.id, i.name, i.min_stock HAVING i.min_stock > 0 AND stock <= i.min_stock ORDER BY stock');
        $slim = fn ($p) => ['id' => $p->id, 'name' => $p->name, 'client' => $p->client_name, 'amount' => Util::num($p->amount), 'nextDue' => $p->next_due, 'status' => $p->st['key'], 'days' => $p->st['days']];
        return ['thisWeek' => $tw, 'lastWeek' => $lw, 'newClients' => $nc, 'newCodes' => $nq, 'growth' => $growth, 'risk' => $risk,
            'upcoming' => array_values(array_map($slim, array_filter($plans, fn ($p) => $p->st['days'] !== null && $p->st['days'] >= 0 && $p->st['days'] <= 7))),
            'overdue' => array_values(array_map($slim, array_filter($plans, fn ($p) => $p->st['key'] === 'vencido'))),
            'suspended' => array_values(array_map($slim, array_filter($plans, fn ($p) => $p->st['key'] === 'suspendido'))),
            'lowStock' => $low];
    }
}
