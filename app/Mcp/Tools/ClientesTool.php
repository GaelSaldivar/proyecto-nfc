<?php

namespace App\Mcp\Tools;

use App\Mcp\Consulta;
use App\Support\Billing;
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

/** «¿Quiénes son mis clientes?», «¿qué clientes deben?», «datos de Café Aroma»: la lista de la sección Clientes con su cobranza. */
#[Name('clientes')]
#[Title('Clientes')]
#[Description('Lista o busca clientes con su contacto, WhatsApp, fecha de alta, cuántos códigos tienen, sus escaneos de los últimos 30 días, '
    .'sus planes de cobro (monto, periodo, próximo pago y estado) y si tienen acceso al portal. '
    .'Filtra por nombre (o parte) y por estado de cobro: al_corriente, por_vencer, vencido, suspendido, pausado o sin_plan. Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class ClientesTool extends Tool
{
    private const MAX = 100;

    public function schema(JsonSchema $schema): array
    {
        return [
            'buscar' => $schema->string()->description('Opcional: nombre del cliente o parte de él (sin importar acentos ni mayúsculas), o su id.'),
            'estado' => $schema->string()->enum([...array_keys(Billing::STATUS), 'sin_plan'])->description('Opcional: solo clientes con un plan en ese estado (o sin ningún plan).'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $status = $request->get('estado');
        if ($status !== null && $status !== '' && ! in_array($status, [...array_keys(Billing::STATUS), 'sin_plan'], true)) {
            return Response::error('Estado no válido: usa al_corriente, por_vencer, vencido, suspendido, pausado o sin_plan.');
        }
        $term = trim((string) $request->get('buscar', ''));

        $q = DB::table('clients')->select('id', 'name', 'contact', 'whatsapp', 'created_at', 'portal_enabled')->orderBy('name');
        if ($term !== '') {
            $ids = array_map(fn ($c) => $c->id, ReporteClienteTool::findClients($term));
            if (! $ids) {
                return Response::text("No encontré ningún cliente que se llame «{$term}».");
            }
            $q->whereIn('id', $ids);
        }
        $clients = $q->get()->all();
        if (! $clients) {
            return Response::text('Todavía no hay clientes registrados en la sección Clientes.');
        }

        $plans = [];
        foreach (Tasks::plansWithInfo() as $p) {
            if ($p->client_id) {
                $plans[$p->client_id][] = $p;
            }
        }
        $codes = DB::table('qrs')->whereNotNull('client_id')->selectRaw('client_id, COUNT(*) AS n')->groupBy('client_id')->pluck('n', 'client_id')->all();
        $scans = DB::table('scans')->join('qrs', 'qrs.code', '=', 'scans.code')->whereNotNull('qrs.client_id')->where('scans.at', '>=', Util::isoAgo(30))
            ->selectRaw('qrs.client_id AS client_id, COUNT(*) AS n')->groupBy('qrs.client_id')->pluck('n', 'client_id')->all();

        $rows = [];
        foreach ($clients as $c) {
            $own = $plans[$c->id] ?? [];
            if ($status === 'sin_plan' && $own) {
                continue;
            }
            if ($status && $status !== 'sin_plan' && ! array_filter($own, fn ($p) => $p->st['key'] === $status)) {
                continue;
            }
            $rows[] = [
                'id' => $c->id,
                'nombre' => $c->name,
                'contacto' => $c->contact ?: null,
                'whatsapp' => $c->whatsapp ?: null,
                'alta' => Consulta::mxDate($c->created_at),
                'codigos' => (int) ($codes[$c->id] ?? 0),
                'escaneos_30_dias' => (int) ($scans[$c->id] ?? 0),
                'portal' => (bool) $c->portal_enabled,
                'planes' => array_map(fn ($p) => [
                    'nombre' => $p->name,
                    'monto' => Util::num($p->amount),
                    'periodo' => Billing::PERIODS[$p->period] ?? $p->period,
                    'proximo_pago' => $p->next_due,
                    'estado' => Consulta::statusLabel($p->st['key']),
                    'dias_para_el_pago' => $p->st['days'],
                ], $own),
            ];
        }
        if (! $rows) {
            return Response::text('Ningún cliente coincide con ese filtro.');
        }

        return Response::structured([
            'total' => count($rows),
            'clientes' => array_slice($rows, 0, self::MAX),
            ...(count($rows) > self::MAX ? ['aviso' => 'Solo se muestran los primeros '.self::MAX.'; busca por nombre para ver otros.'] : []),
            'nota' => 'dias_para_el_pago negativo = días de atraso. Montos en MXN.',
        ]);
    }
}
