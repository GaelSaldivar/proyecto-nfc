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

/** «¿Quién cambió el menú de X?», «¿qué pasó hoy en el panel?»: el Registro de actividad (sin direcciones IP). */
#[Name('actividad')]
#[Title('Registro de actividad')]
#[Description('Los movimientos más recientes del Registro de actividad: fecha y hora de México, quién lo hizo (admin, cliente, sistema o mcp), '
    .'la acción, el código y el detalle. Filtra por texto, por código y por quién lo hizo. Solo consulta.')]
#[IsReadOnly]
#[IsIdempotent]
class ActividadTool extends Tool
{
    private const ACTORS = ['admin', 'cliente', 'sistema', 'mcp'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'buscar' => $schema->string()->description('Opcional: texto a buscar en el detalle (por ejemplo el nombre de un cliente).'),
            'codigo' => $schema->string()->description('Opcional: solo lo de este código.'),
            'quien' => $schema->string()->enum(self::ACTORS)->description('Opcional: admin (el panel), cliente (su portal), sistema (tareas automáticas) o mcp (consultas del asistente).'),
            'limite' => $schema->integer()->min(1)->max(50)->description('Opcional: cuántos movimientos, de 1 a 50 (20 por defecto).'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $q = DB::table('activity')->orderByDesc('id');
        $actor = $request->get('quien');
        if (in_array($actor, self::ACTORS, true)) {
            $q->where('actor', $actor);
        }
        $code = trim((string) $request->get('codigo', ''));
        if ($code !== '') {
            $q->where('code', $code);
        }
        $term = mb_substr(trim((string) $request->get('buscar', '')), 0, 60);
        if ($term !== '') {
            $q->where(fn ($w) => $w->where('detail', 'like', Consulta::like($term))->orWhere('code', $term));
        }

        $rows = $q->limit(max(1, min(50, (int) ($request->get('limite') ?: 20))))->get(['at', 'actor', 'action', 'code', 'detail'])->all();
        if (! $rows) {
            return Response::text('No hay movimientos que coincidan.');
        }

        return Response::structured(['movimientos' => array_map(fn ($r) => [
            'cuando' => Consulta::mxDateTime($r->at),
            'quien' => $r->actor,
            'accion' => $r->action,
            'codigo' => $r->code,
            'detalle' => $r->detail,
        ], $rows)]);
    }
}
