<?php

namespace App\Mcp;

use App\Mcp\Servers\QrServer;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Content\Text;
use Laravel\Mcp\Server\Tool;

/**
 * Las herramientas del servidor MCP usadas desde dentro de la aplicación (el Asistente del panel).
 * Son exactamente las de QrServer: al agregar una herramienta allí, el Asistente también la puede usar.
 */
class ToolRunner
{
    /** @return array<string, Tool> nombre => herramienta */
    public static function tools(): array
    {
        $classes = (new \ReflectionClass(QrServer::class))->getProperty('tools')->getDefaultValue();
        $out = [];
        foreach ($classes as $class) {
            $tool = app($class);
            $out[$tool->name()] = $tool;
        }
        return $out;
    }

    /** Definiciones para la API de Claude: nombre, descripción y esquema de entrada de cada herramienta */
    public static function definitions(): array
    {
        return array_values(array_map(function (Tool $t) {
            $a = $t->toArray();
            return ['name' => $a['name'], 'description' => (string) ($a['description'] ?? ''), 'inputSchema' => $a['inputSchema']];
        }, self::tools()));
    }

    /**
     * Ejecuta una herramienta y devuelve su resultado como texto (JSON si es estructurado).
     *
     * @return array{text: string, error: bool}
     */
    public static function run(string $name, array $args): array
    {
        $tool = self::tools()[$name] ?? null;
        if (!$tool) return ['text' => "No existe la herramienta «{$name}».", 'error' => true];
        try {
            $res = app()->call([$tool, 'handle'], ['request' => new Request($args)]);
        } catch (\Throwable $e) {
            report($e);
            return ['text' => 'La consulta falló por un error interno.', 'error' => true];
        }
        $responses = $res instanceof ResponseFactory ? $res->responses()->all() : [$res];
        $texts = [];
        $error = false;
        foreach ($responses as $r) {
            if (!$r instanceof Response) continue;
            $error = $error || $r->isError();
            $c = $r->content();
            if ($c instanceof Text) $texts[] = (string) $c;
        }
        return ['text' => implode("\n", $texts) ?: '(sin resultado)', 'error' => $error];
    }

    /** Texto para el Registro de actividad: «enlace_reporte_cliente · cliente: Café Aroma · mes: octubre» */
    public static function describe(string $name, array $args): string
    {
        $parts = [mb_substr($name, 0, 60)];
        foreach ($args as $k => $v) {
            if (is_scalar($v)) $parts[] = mb_substr((string) $k, 0, 30) . ': ' . mb_substr((string) $v, 0, 80);
        }
        return implode(' · ', $parts);
    }
}
