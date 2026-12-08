<?php

namespace App\Mcp\Tools;

use App\Mcp\Consulta;
use App\Support\Billing;
use App\Support\Report;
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

/** «¿Quién me debe?», «¿cuánto cobré en noviembre?», «¿qué pagos vencen esta semana?»: la sección Cobranza. */
#[Name('cobranza')]
#[Title('Cobranza: planes y pagos')]
#[Description('Planes de cobro con su cliente, monto, periodo, próximo pago, días de gracia y estado (al corriente, por vencer, vencido, suspendido o cobro pausado), '
    .'y los pagos registrados de un mes (folio, cliente, plan, monto, fecha y forma de pago) con su total. '
    .'Filtra por estado del plan y por cliente; el mes de los pagos acepta «octubre», «el mes pasado» o «2026-10» (este mes por defecto). '
    .'No incluye datos bancarios. Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class CobranzaTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'estado' => $schema->string()->enum(array_keys(Billing::STATUS))->description('Opcional: solo planes en este estado.'),
            'cliente' => $schema->string()->description('Opcional: solo los planes y pagos de este cliente (nombre o id).'),
            'mes_pagos' => $schema->string()->description('Opcional: mes de los pagos a listar (este mes por defecto).'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $status = $request->get('estado');
        if ($status !== null && $status !== '' && ! array_key_exists($status, Billing::STATUS)) {
            return Response::error('Estado no válido: usa al_corriente, por_vencer, vencido, suspendido o pausado.');
        }
        $client = null;
        $clientText = trim((string) $request->get('cliente', ''));
        if ($clientText !== '') {
            $client = Consulta::oneClient($clientText);
            if (is_string($client)) {
                return Response::error($client);
            }
        }
        $monthText = trim((string) $request->get('mes_pagos', ''));
        $month = $monthText === '' ? Report::currentMonth() : Report::parseMonth($monthText);
        if (! $month) {
            return Response::error("No entendí el mes «{$monthText}». Escríbelo como «octubre», «el mes pasado» o «2026-10».");
        }

        $plans = array_values(array_filter(Tasks::plansWithInfo(), fn ($p) => (! $client || $p->client_id === $client->id) && (! $status || $p->st['key'] === $status)));
        $planRows = array_map(fn ($p) => [
            'plan' => $p->name,
            'cliente' => $p->client_name,
            'monto' => Util::num($p->amount),
            'periodo' => Billing::PERIODS[$p->period] ?? $p->period,
            'proximo_pago' => $p->next_due,
            'dias_para_el_pago' => $p->st['days'],
            'dias_de_gracia' => (int) $p->grace_days,
            'suspende_solo' => (bool) $p->auto_suspend,
            'estado' => Consulta::statusLabel($p->st['key']),
        ], $plans);

        $pq = DB::table('payments')->where('paid_at', 'like', "{$month}%")->orderByDesc('paid_at')->orderByDesc('folio');
        if ($client) {
            $pq->where('client_id', $client->id);
        }
        $payments = $pq->get(['folio', 'client_name', 'plan_name', 'amount', 'periods', 'period_from', 'period_to', 'paid_at', 'method'])->all();

        return Response::structured([
            'planes' => ['total' => count($planRows), 'lista' => $planRows],
            'pagos' => [
                'mes' => Report::monthLabel($month),
                'cantidad' => count($payments),
                'total_cobrado' => Util::num(array_sum(array_map(fn ($p) => (float) $p->amount, $payments))),
                'lista' => array_map(fn ($p) => [
                    'folio' => (int) $p->folio,
                    'cliente' => $p->client_name,
                    'plan' => $p->plan_name,
                    'monto' => Util::num($p->amount),
                    'periodos' => (int) $p->periods,
                    'cubre' => $p->period_from && $p->period_to ? "{$p->period_from} a {$p->period_to}" : null,
                    'fecha' => $p->paid_at,
                    'forma_de_pago' => $p->method,
                ], $payments),
            ],
            'nota' => 'dias_para_el_pago negativo = días de atraso. Montos en MXN.',
        ]);
    }
}
