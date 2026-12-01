<?php

namespace App\Mcp\Tools;

use App\Support\Crypto;
use App\Support\Report;
use App\Support\Util;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\ResponseFactory;

/** «Mándame el enlace del reporte de octubre de tal cliente»: el mismo enlace firmado que da el botón «Reporte» del panel. */
#[Name('enlace_reporte_cliente')]
#[Title('Enlace del reporte mensual de un cliente')]
#[Description('Devuelve el enlace firmado del reporte mensual de lecturas de un cliente (página web y PDF), el mismo que da el botón «Reporte» del panel. '
    . 'Busca al cliente por nombre (o parte del nombre) o por su id. Si varios clientes coinciden, devuelve la lista para elegir. Solo consulta, no cambia nada.')]
#[IsReadOnly]
#[IsIdempotent]
class ReporteClienteTool extends Tool
{
    private const MAX_MATCHES = 10;

    public function schema(JsonSchema $schema): array
    {
        return [
            'cliente' => $schema->string()->description('Nombre del cliente (o parte de él, sin importar acentos ni mayúsculas) o su id.')->required(),
            'mes' => $schema->string()->description('Mes del reporte: «octubre», «octubre de 2025», «el mes pasado», «este mes», «hace 2 meses» o «AAAA-MM».')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $text = $request->get('mes');
        $month = is_string($text) ? Report::parseMonth($text) : null;
        if (!$month) return Response::error('No entendí el mes «' . (is_scalar($text) ? $text : '') . '». Escríbelo como «octubre», «octubre de 2025», «el mes pasado» o «2025-10».');
        $current = Report::currentMonth();
        if ($month > $current) return Response::error('El reporte de ' . Report::monthLabel($month) . ' todavía no existe: el mes en curso es ' . Report::monthLabel($current) . '.');

        $query = $request->get('cliente');
        $query = is_string($query) ? trim($query) : '';
        if ($query === '') return Response::error('Dime el nombre del cliente.');

        $found = self::findClients($query);
        if (!$found) return Response::error("No encontré ningún cliente que se llame «{$query}». Revisa el nombre en la sección Clientes.");
        if (count($found) > 1) {
            return Response::error("Hay varios clientes que coinciden con «{$query}»; dime cuál (puedes usar el id):\n"
                . implode("\n", array_map(fn ($c) => "- {$c->name} (id {$c->id})", array_slice($found, 0, self::MAX_MATCHES))));
        }
        $client = $found[0];

        if (!Crypto::secret()) return Response::error('Falta QR_SESSION_SECRET en el archivo .env: sin ella los enlaces de reporte no se pueden firmar.');
        $url = Crypto::reportUrl(config('qr.base_url'), 'k', $client->id, $month);
        $codes = DB::table('qrs')->where('client_id', $client->id)->count();

        $out = [
            'cliente' => ['id' => $client->id, 'nombre' => $client->name],
            'mes' => $month,
            'mes_texto' => Report::monthLabel($month) . ($month === $current ? ' (en curso)' : ''),
            'enlace' => $url,
            'enlace_pdf' => $url . '.pdf',
            'codigos' => $codes,
        ];
        if (!$codes) $out['aviso'] = 'Este cliente no tiene códigos asignados: el reporte saldrá vacío.';
        return Response::structured($out);
    }

    /**
     * Clientes que coinciden: primero el id exacto, luego el nombre exacto y luego los que lo contienen
     * (sin importar acentos ni mayúsculas). Solo se leen id y nombre.
     *
     * @return array<int, object{id: string, name: string}>
     */
    public static function findClients(string $query): array
    {
        $byId = preg_match('/^[a-z0-9]{6,20}$/', $query) ? DB::table('clients')->select('id', 'name')->where('id', $query)->first() : null;
        if ($byId) return [$byId];
        $norm = fn (string $s) => trim(preg_replace('/\s+/u', ' ', mb_strtolower(Util::stripAccents($s))));
        $q = $norm($query);
        $all = DB::table('clients')->select('id', 'name')->orderBy('name')->get()->all();
        $exact = array_values(array_filter($all, fn ($c) => $norm($c->name) === $q));
        if ($exact) return $exact;
        $words = explode(' ', $q);
        return array_values(array_filter($all, function ($c) use ($norm, $words) {
            $name = $norm($c->name);
            foreach ($words as $w) if (!str_contains($name, $w)) return false;
            return true;
        }));
    }
}
