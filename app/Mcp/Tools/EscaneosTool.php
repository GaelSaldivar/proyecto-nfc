<?php

namespace App\Mcp\Tools;

use App\Mcp\Consulta;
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

/** «¿Cuántos escaneos hubo esta semana?», «¿de dónde escanean el menú de X?»: las estadísticas de lecturas del panel. */
#[Name('escaneos')]
#[Title('Estadísticas de escaneos')]
#[Description('Estadísticas de escaneos (lecturas de QR o NFC) en un periodo: total, por día, por hora del día, códigos más escaneados, '
    .'países, ciudades, dispositivos, sistemas y si fue por QR o NFC. Periodo: un mes («octubre», «el mes pasado», «2026-10») o los últimos N días (30 por defecto). '
    .'Se puede limitar a un código o a los códigos de un cliente. Las fechas y horas son de México. Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class EscaneosTool extends Tool
{
    private const TOP = 10;

    public function schema(JsonSchema $schema): array
    {
        return [
            'dias' => $schema->integer()->min(1)->max(Consulta::MAX_DAYS)->description('Opcional: últimos N días (30 por defecto). Se ignora si se da «mes».'),
            'mes' => $schema->string()->description('Opcional: un mes, como «octubre», «el mes pasado», «este mes» o «2026-10».'),
            'codigo' => $schema->string()->description('Opcional: solo este código (el código exacto, por ejemplo «Ab12cd»).'),
            'cliente' => $schema->string()->description('Opcional: solo los códigos de este cliente (nombre o id).'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $period = Consulta::period($request->get('mes'), $request->get('dias'));
        if (isset($period['error'])) {
            return Response::error($period['error']);
        }

        $scope = 'todos los códigos';
        $base = DB::table('scans as s')->where('s.at', '>=', $period['from'])->where('s.at', '<', $period['to']);
        $code = trim((string) $request->get('codigo', ''));
        if ($code !== '') {
            $qr = DB::table('qrs')->where('code', $code)->first(['code', 'name']);
            if (! $qr) {
                return Response::error("No existe el código «{$code}».");
            }
            $base->where('s.code', $qr->code);
            $scope = "código {$qr->code} ({$qr->name})";
        }
        $client = trim((string) $request->get('cliente', ''));
        if ($client !== '') {
            $c = Consulta::oneClient($client);
            if (is_string($c)) {
                return Response::error($c);
            }
            $base->whereIn('s.code', DB::table('qrs')->where('client_id', $c->id)->select('code'));
            $scope = ($code !== '' ? "{$scope} de " : 'códigos de ').$c->name;
        }

        $total = (clone $base)->count();
        $out = ['periodo' => $period['label'], 'alcance' => $scope, 'total' => $total];
        if (! $total) {
            return Response::structured($out + ['aviso' => 'No hubo escaneos en ese periodo.']);
        }

        // Por hora UTC (portátil entre bases) y luego a fecha y hora de México
        $byDay = [];
        $byHour = array_fill(0, 24, 0);
        foreach ((clone $base)->selectRaw('SUBSTR(s.at, 1, 13) AS h, COUNT(*) AS n')->groupBy('h')->get() as $r) {
            $t = gmmktime((int) substr($r->h, 11, 2), 0, 0, (int) substr($r->h, 5, 2), (int) substr($r->h, 8, 2), (int) substr($r->h, 0, 4)) - 6 * 3600;
            $day = gmdate('Y-m-d', $t);
            $byDay[$day] = ($byDay[$day] ?? 0) + (int) $r->n;
            $byHour[(int) gmdate('G', $t)] += (int) $r->n;
        }
        ksort($byDay);
        $hours = [];
        foreach ($byHour as $h => $n) {
            if ($n) {
                $hours[sprintf('%02d:00', $h)] = $n;
            }
        }

        $count = fn (string $col) => (clone $base)->selectRaw("COALESCE(s.{$col}, '') AS k, COUNT(*) AS n")->groupBy('k')->orderByDesc('n')->limit(self::TOP)
            ->get()->mapWithKeys(fn ($r) => [($r->k !== '' ? $r->k : 'desconocido') => (int) $r->n])->all();

        $out += [
            'por_dia' => $byDay,
            'por_hora' => $hours,
            'por_origen' => $count('source'),
            'paises' => $count('country'),
            'ciudades' => $count('city'),
            'dispositivos' => $count('device'),
            'sistemas' => $count('os'),
        ];
        if ($code === '') {
            $out['codigos_mas_escaneados'] = (clone $base)->join('qrs as q', 'q.code', '=', 's.code')->leftJoin('clients as c', 'c.id', '=', 'q.client_id')
                ->selectRaw('s.code AS codigo, q.name AS nombre, c.name AS cliente, COUNT(*) AS escaneos')->groupBy('s.code', 'q.name', 'c.name')
                ->orderByDesc('escaneos')->limit(self::TOP)->get()->map(fn ($r) => [...(array) $r, 'escaneos' => (int) $r->escaneos])->all();
        }

        return Response::structured($out);
    }
}
