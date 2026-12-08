<?php

namespace App\Mcp\Tools;

use App\Mcp\Consulta;
use App\Support\Report;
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

/** «¿Qué códigos tiene tal cliente?», «¿cuál es el más escaneado?», «¿a dónde lleva el QR X?»: la lista de la sección Códigos. */
#[Name('codigos')]
#[Title('Códigos QR y NFC')]
#[Description('Lista o busca códigos con su nombre, tipo (enlace, archivo, tarjeta, menú, Wi-Fi o sin contenido), si está activo o pausado, '
    .'a dónde lleva (solo los de tipo enlace), su enlace público, total de escaneos, último escaneo, cliente, lote, si tiene NFC grabado y fecha de creación. '
    .'Filtra por texto (nombre o código), tipo, cliente, lote y estado; ordena por recientes, más escaneados, menos escaneados o nombre. '
    .'Devuelve el total que coincide aunque solo muestre los primeros. Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class CodigosTool extends Tool
{
    private const ORDERS = ['recientes', 'mas_escaneados', 'menos_escaneados', 'nombre'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'buscar' => $schema->string()->description('Opcional: parte del nombre o del código.'),
            'tipo' => $schema->string()->enum(array_keys(Report::KIND))->description('Opcional: url (enlace), file (archivo), card (tarjeta), menu, wifi o empty (sin contenido).'),
            'cliente' => $schema->string()->description('Opcional: nombre o id del cliente dueño de los códigos.'),
            'lote' => $schema->string()->description('Opcional: nombre del lote.'),
            'estado' => $schema->string()->enum(['activo', 'pausado'])->description('Opcional: solo activos o solo pausados.'),
            'orden' => $schema->string()->enum(self::ORDERS)->description('Opcional: recientes (por defecto), mas_escaneados, menos_escaneados o nombre.'),
            'limite' => $schema->integer()->min(1)->max(100)->description('Opcional: cuántos mostrar, de 1 a 100 (25 por defecto).'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $q = DB::table('qrs as q')->leftJoin('clients as c', 'c.id', '=', 'q.client_id')
            ->select('q.code', 'q.name', 'q.kind', 'q.active', 'q.destination', 'q.scans', 'q.last_scan_at', 'q.batch', 'q.nfc_at', 'q.created_at', 'c.name as client');

        $kind = $request->get('tipo');
        if ($kind !== null && $kind !== '') {
            if (! array_key_exists($kind, Report::KIND)) {
                return Response::error('Tipo no válido: usa url, file, card, menu, wifi o empty.');
            }
            $q->where('q.kind', $kind);
        }
        $term = trim((string) $request->get('buscar', ''));
        if ($term !== '') {
            $q->where(fn ($w) => $w->where('q.name', 'like', Consulta::like($term))->orWhere('q.code', $term));
        }
        $client = trim((string) $request->get('cliente', ''));
        if ($client !== '') {
            $c = Consulta::oneClient($client);
            if (is_string($c)) {
                return Response::error($c);
            }
            $q->where('q.client_id', $c->id);
        }
        $batch = trim((string) $request->get('lote', ''));
        if ($batch !== '') {
            $q->where('q.batch', 'like', Consulta::like($batch));
        }
        $state = $request->get('estado');
        if ($state === 'activo' || $state === 'pausado') {
            $q->where('q.active', $state === 'activo' ? 1 : 0);
        }

        $total = (clone $q)->count();
        if (! $total) {
            return Response::text('Ningún código coincide con esa búsqueda.');
        }

        $order = in_array($request->get('orden'), self::ORDERS, true) ? $request->get('orden') : 'recientes';
        match ($order) {
            'mas_escaneados' => $q->orderByDesc('q.scans')->orderBy('q.name'),
            'menos_escaneados' => $q->orderBy('q.scans')->orderBy('q.name'),
            'nombre' => $q->orderBy('q.name'),
            default => $q->orderByDesc('q.created_at'),
        };
        $limit = max(1, min(100, (int) ($request->get('limite') ?: 25)));
        $base = rtrim((string) config('qr.base_url'), '/');

        $rows = array_map(fn ($r) => [
            'codigo' => $r->code,
            'nombre' => $r->name,
            'tipo' => Consulta::kindLabel($r->kind),
            'activo' => (bool) $r->active,
            'lleva_a' => $r->kind === 'url' ? ($r->destination ?: null) : null,
            'enlace_publico' => "{$base}/r/{$r->code}",
            'escaneos' => (int) $r->scans,
            'ultimo_escaneo' => Consulta::mxDateTime($r->last_scan_at),
            'cliente' => $r->client,
            'lote' => $r->batch ?: null,
            'nfc_grabado' => $r->nfc_at !== null,
            'creado' => Consulta::mxDate($r->created_at),
        ], $q->limit($limit)->get()->all());

        return Response::structured([
            'total_que_coinciden' => $total,
            'mostrados' => count($rows),
            'orden' => $order,
            'codigos' => $rows,
        ]);
    }
}
