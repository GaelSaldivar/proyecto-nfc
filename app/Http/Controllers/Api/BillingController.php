<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Billing;
use App\Support\Qr;
use App\Support\Respond;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cobranza: planes (uno o varios códigos) y pagos. */
class BillingController extends Controller
{
    private function api(object $p, array $codes = []): array
    {
        $st = Billing::status($p);
        return ['id' => $p->id, 'name' => $p->name, 'clientId' => $p->client_id ?: null, 'period' => $p->period, 'amount' => Util::num($p->amount), 'nextDue' => $p->next_due,
            'graceDays' => (int) $p->grace_days, 'autoSuspend' => (bool) $p->auto_suspend, 'active' => (bool) $p->active, 'notes' => $p->notes ?: '',
            'status' => $st['key'], 'days' => $st['days'], 'codes' => $codes, 'createdAt' => $p->created_at];
    }

    private function setCodes(string $id, array $codes): void
    {
        DB::table('qrs')->where('plan_id', $id)->update(['plan_id' => null]);
        foreach (Util::chunks($codes) as $chunk) DB::table('qrs')->whereIn('code', $chunk)->update(['plan_id' => $id]);
    }

    private function codesOf(string $id): array { return DB::table('qrs')->where('plan_id', $id)->orderBy('seq')->pluck('code')->all(); }
    private function find(string $id): ?object { return DB::table('plans')->where('id', $id)->first(); }

    public function index()
    {
        $plans = DB::table('plans')->orderBy('next_due')->orderBy('name')->get();
        $links = DB::table('qrs')->select('code', 'plan_id')->whereNotNull('plan_id')->orderBy('seq')->get();
        $last = DB::table('payments')->selectRaw('plan_id, MAX(paid_at) AS last')->groupBy('plan_id')->pluck('last', 'plan_id');
        $t = Util::todayMx();
        $month = DB::selectOne('SELECT COALESCE(SUM(amount), 0) AS s, COUNT(*) AS n FROM payments WHERE LEFT(paid_at, 7) = ?', [substr($t, 0, 7)]);
        return Respond::json(['today' => $t, 'paidThisMonth' => Util::num($month->s), 'paymentsThisMonth' => (int) $month->n, 'methods' => Billing::METHODS,
            'plans' => $plans->map(fn ($r) => $this->api($r, $links->where('plan_id', $r->id)->pluck('code')->values()->all()) + ['lastPaid' => $last[$r->id] ?? null])->all()]);
    }

    public function store(Request $req)
    {
        $b = $this->body($req);
        $f = Billing::planFields($b);
        if (isset($f['error'])) return Respond::error($f['error'], 400);
        $client = !empty($b['clientId']) ? DB::table('clients')->select('id', 'name')->where('id', (string) $b['clientId'])->first() : null;
        if (!empty($b['clientId']) && !$client) return Respond::error('Ese cliente no existe.', 404);
        $id = Util::randomId(10);
        $t = Util::now();
        $x = $f['plan'];
        DB::table('plans')->insert(['id' => $id, ...$x, 'client_id' => $client?->id, 'created_at' => $t, 'updated_at' => $t]);
        $codes = $this->validCodes($b['codes'] ?? null);
        $this->setCodes($id, $codes);
        Activity::log($req, 'admin', 'cobranza', count($codes) === 1 ? $codes[0] : null, "Nuevo plan «{$x['name']}»" . ($client ? " de {$client->name}" : '') . ': ' . mb_strtolower(Billing::PERIODS[$x['period']]) . ', ' . Billing::money($x['amount']) . ', ' . count($codes) . ' código(s)');
        return Respond::json($this->api($this->find($id), $codes), 201);
    }

    public function update(Request $req, string $id)
    {
        $row = $this->find($id);
        if (!$row) return Respond::error('Ese plan no existe.', 404);
        $b = $this->body($req);
        $f = Billing::planFields($b, (array) $row);
        if (isset($f['error'])) return Respond::error($f['error'], 400);
        $clientId = $row->client_id;
        if (array_key_exists('clientId', $b)) {
            $clientId = $b['clientId'] ? DB::table('clients')->where('id', (string) $b['clientId'])->value('id') : null;
            if ($b['clientId'] && !$clientId) return Respond::error('Ese cliente no existe.', 404);
        }
        $x = $f['plan'];
        DB::table('plans')->where('id', $row->id)->update([...$x, 'client_id' => $clientId, 'updated_at' => Util::now()]);
        if (is_array($b['codes'] ?? null)) $this->setCodes($row->id, $this->validCodes($b['codes']));
        Activity::log($req, 'admin', 'cobranza', null, "Editó el plan «{$x['name']}»" . ($x['active'] !== (int) $row->active ? ($x['active'] ? ' (cobro reactivado)' : ' (cobro pausado)') : ''));
        return Respond::json($this->api($this->find($row->id), $this->codesOf($row->id)));
    }

    public function destroy(Request $req, string $id)
    {
        $row = $this->find($id);
        if (!$row) return Respond::error('Ese plan no existe.', 404);
        DB::transaction(function () use ($row) {
            DB::table('qrs')->where('plan_id', $row->id)->update(['plan_id' => null]);
            DB::table('plans')->where('id', $row->id)->delete();
        });
        Activity::log($req, 'admin', 'cobranza', null, "Eliminó el plan «{$row->name}» (sus pagos se conservan)");
        return Respond::json(['ok' => true]);
    }

    /** Registrar pago: adelanta el próximo cobro y reactiva si estaba suspendido */
    public function pay(Request $req, string $id)
    {
        $row = $this->find($id);
        if (!$row) return Respond::error('Ese plan no existe.', 404);
        $b = $this->body($req);
        $periods = is_numeric($b['periods'] ?? 1) ? (int) round((float) ($b['periods'] ?? 1)) : 0;
        if (!($periods >= 1 && $periods <= 24)) return Respond::error('Los periodos van de 1 a 24.', 400);
        if (!array_key_exists('amount', $b) || $b['amount'] === '' || $b['amount'] === null) $amount = round((float) $row->amount * $periods, 2);
        else {
            $raw = preg_replace('/[$,\s]/', '', (string) $b['amount']);
            if (!is_numeric($raw)) return Respond::error('El monto no es válido.', 400);
            $amount = round((float) $raw, 2);
        }
        if (!($amount >= 0 && $amount <= 1e7)) return Respond::error('El monto no es válido.', 400);
        $paidAt = !empty($b['paidAt']) ? (string) $b['paidAt'] : Util::todayMx();
        if (!preg_match(Billing::DATE_RE, $paidAt)) return Respond::error('La fecha del pago no es válida.', 400);
        $method = in_array($b['method'] ?? null, Billing::METHODS, true) ? $b['method'] : 'Efectivo';
        $from = $row->next_due;
        $next = Billing::addPeriods($from, $row->period, $periods, $row->anchor_day);
        $to = Billing::addDays($next, -1);
        $client = $row->client_id ? DB::table('clients')->select('id', 'name')->where('id', $row->client_id)->first() : null;
        $pid = Util::randomId(12);
        $t = Util::now();
        DB::transaction(function () use ($pid, $row, $client, $amount, $periods, $from, $to, $paidAt, $method, $b, $t, $next) {
            $folio = (int) DB::table('payments')->lockForUpdate()->max('folio') + 1;
            DB::table('payments')->insert(['id' => $pid, 'folio' => $folio, 'plan_id' => $row->id, 'plan_name' => $row->name, 'client_id' => $client?->id, 'client_name' => $client?->name,
                'amount' => $amount, 'periods' => $periods, 'period_from' => $from, 'period_to' => $to, 'paid_at' => $paidAt, 'method' => $method,
                'notes' => mb_substr(trim((string) ($b['notes'] ?? '')), 0, 300) ?: null, 'created_at' => $t]);
            DB::table('plans')->where('id', $row->id)->update(['next_due' => $next, 'updated_at' => $t]);
        });
        Activity::log($req, 'admin', 'pago', null, ($client?->name ?: $row->name) . ' pagó ' . Billing::money($amount) . " · «{$row->name}» del " . Billing::fmtDay($from) . ' al ' . Billing::fmtDay($to));
        $row->next_due = $next;
        $pay = (array) DB::table('payments')->where('id', $pid)->first();
        $pay['amount'] = Util::num($pay['amount']);
        return Respond::json(['payment' => $pay, 'plan' => $this->api($row, $this->codesOf($row->id))], 201);
    }

    public function payments(Request $req)
    {
        $q = DB::table('payments')->orderByDesc('paid_at')->orderByDesc('folio')->limit(300);
        if ($plan = $req->query('plan')) $q->where('plan_id', $plan);
        elseif ($client = $req->query('client')) $q->where('client_id', $client);
        return Respond::json($q->get()->map(function ($p) { $p->amount = Util::num($p->amount); return $p; })->all());
    }

    /** Solo el último pago de un plan (para no desordenar sus fechas) */
    public function destroyPayment(Request $req, string $id)
    {
        $pay = DB::table('payments')->where('id', $id)->first();
        if (!$pay) return Respond::error('Ese pago no existe.', 404);
        $plan = $pay->plan_id ? $this->find($pay->plan_id) : null;
        $last = $pay->plan_id ? DB::table('payments')->where('plan_id', $pay->plan_id)->orderByDesc('folio')->value('id') : null;
        if ($plan && $last !== $pay->id) return Respond::error('Solo puedes borrar el último pago de un plan.', 409);
        DB::transaction(function () use ($pay, $plan) {
            DB::table('payments')->where('id', $pay->id)->delete();
            if ($plan && $pay->period_from) DB::table('plans')->where('id', $plan->id)->update(['next_due' => $pay->period_from, 'updated_at' => Util::now()]);
        });
        Activity::log($req, 'admin', 'pago', null, "Borró el pago folio {$pay->folio} de " . ($pay->client_name ?: $pay->plan_name) . ' (' . Billing::money($pay->amount) . ')');
        return Respond::json(['ok' => true]);
    }
}
