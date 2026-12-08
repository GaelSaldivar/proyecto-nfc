<?php

namespace App\Mcp\Tools;

use App\Mcp\Consulta;
use App\Support\Billing;
use App\Support\Inventory;
use App\Support\Tasks;
use App\Support\Util;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** «¿Cuántos clientes activos tengo?», «¿cómo va el negocio?»: los totales de todo el panel en una sola consulta. */
#[Name('resumen_negocio')]
#[Title('Resumen del negocio')]
#[Description('Totales de todo el panel: códigos (por tipo, activos, pausados, con cliente, NFC grabados, en papelera, lotes), '
    .'clientes (total, con plan activo, al corriente, con pagos vencidos o suspendidos, con códigos, con acceso al portal), '
    .'cobranza (planes por estado, cobrado este mes y el pasado, ingreso mensual de los planes activos), '
    .'escaneos (hoy, 7 días, 30 días, total), inventario por reponer y diseños de placa. Úsala primero para preguntas generales o de «cuántos». Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class ResumenNegocioTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $byKind = DB::table('qrs')->selectRaw('kind, COUNT(*) AS n')->groupBy('kind')->pluck('n', 'kind')->all();
        $kinds = [];
        foreach ($byKind as $k => $n) {
            $kinds[Consulta::kindLabel($k)] = (int) $n;
        }

        $plans = Tasks::plansWithInfo();
        $planStatus = array_fill_keys(array_values(Billing::STATUS), 0);
        $clientStatus = [];   // id de cliente => peor estado de sus planes activos
        $rank = ['al_corriente' => 0, 'por_vencer' => 1, 'vencido' => 2, 'suspendido' => 3];
        $monthly = 0.0;
        foreach ($plans as $p) {
            $planStatus[Consulta::statusLabel($p->st['key'])]++;
            if (! $p->active) {
                continue;
            }
            $monthly += Consulta::monthly($p);
            if ($p->client_id && ($rank[$p->st['key']] ?? -1) >= ($rank[$clientStatus[$p->client_id] ?? ''] ?? -1)) {
                $clientStatus[$p->client_id] = $p->st['key'];
            }
        }
        $countStatus = fn (array $keys) => count(array_filter($clientStatus, fn ($s) => in_array($s, $keys, true)));

        $month = substr(Util::todayMx(), 0, 7);
        $prev = substr(gmdate('Y-m-d', gmmktime(0, 0, 0, (int) substr($month, 5, 2) - 1, 1, (int) substr($month, 0, 4))), 0, 7);
        $paid = fn (string $m) => DB::table('payments')->where('paid_at', 'like', "{$m}%")->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS s')->first();
        [$pm, $pp] = [$paid($month), $paid($prev)];

        $scans = fn (string $from, ?string $to = null) => DB::table('scans')->where('at', '>=', $from)->when($to, fn ($q) => $q->where('at', '<', $to))->count();
        $items = Inventory::items();

        return Response::structured([
            'codigos' => [
                'total' => DB::table('qrs')->count(),
                'activos' => DB::table('qrs')->where('active', 1)->count(),
                'pausados' => DB::table('qrs')->where('active', 0)->count(),
                'por_tipo' => $kinds,
                'asignados_a_un_cliente' => DB::table('qrs')->whereNotNull('client_id')->count(),
                'con_nfc_grabado' => DB::table('qrs')->whereNotNull('nfc_at')->count(),
                'lotes' => DB::table('qrs')->whereNotNull('batch')->where('batch', '!=', '')->distinct()->count('batch'),
                'en_papelera' => DB::table('trash')->count(),
            ],
            'clientes' => [
                'total' => DB::table('clients')->count(),
                'activos_con_plan_de_cobro' => count($clientStatus),
                'al_corriente_o_por_vencer' => $countStatus(['al_corriente', 'por_vencer']),
                'con_pago_vencido' => $countStatus(['vencido']),
                'suspendidos' => $countStatus(['suspendido']),
                'con_codigos_asignados' => DB::table('qrs')->whereNotNull('client_id')->distinct()->count('client_id'),
                'con_acceso_al_portal' => DB::table('clients')->where('portal_enabled', 1)->count(),
                'nuevos_ultimos_30_dias' => DB::table('clients')->where('created_at', '>=', Util::isoAgo(30))->count(),
                'nota' => 'Un cliente «activo» es el que tiene al menos un plan de cobro activo (no pausado); el estado es el de su plan más atrasado.',
            ],
            'cobranza' => [
                'planes_por_estado' => $planStatus,
                'ingreso_mensual_de_planes_activos' => Util::num($monthly),
                'cobrado_este_mes' => ['pagos' => (int) $pm->n, 'total' => Util::num($pm->s)],
                'cobrado_mes_pasado' => ['pagos' => (int) $pp->n, 'total' => Util::num($pp->s)],
                'moneda' => 'MXN',
            ],
            'escaneos' => [
                'hoy' => $scans(Consulta::todayStart()),
                'ultimos_7_dias' => $scans(Util::isoAgo(7)),
                '7_dias_anteriores' => $scans(Util::isoAgo(14), Util::isoAgo(7)),
                'ultimos_30_dias' => $scans(Util::isoAgo(30)),
                'total' => DB::table('scans')->count(),
            ],
            'inventario' => [
                'materiales' => count($items),
                'por_reponer' => array_values(array_map(fn ($i) => $i->name, array_filter($items, fn ($i) => Inventory::isLow($i)))),
            ],
            'disenos_de_placa' => DB::table('designs')->count(),
        ]);
    }
}
