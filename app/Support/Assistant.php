<?php

namespace App\Support;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use Anthropic\Client;
use App\Mcp\ToolRunner;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Asistente del panel: contesta preguntas del dueño con Claude, usando las mismas herramientas del servidor MCP
 * (solo consultas). La conversación vive en el navegador; aquí solo llega el texto de cada turno.
 */
class Assistant
{
    public const MAX_MESSAGES = 20;     // turnos de la conversación que se mandan cada vez
    public const MAX_CHARS = 2000;      // largo máximo de cada mensaje
    private const MAX_ROUNDS = 6;       // vueltas de herramientas por pregunta
    private const MAX_TOKENS = 16000;
    private const TIMEOUT = 90;         // segundos por llamada a Claude
    public const ROUND_SECONDS = 2 * self::TIMEOUT + 30;   // tiempo que PHP le da a cada vuelta (llamada + reintento + herramientas)

    public static function enabled(): bool
    {
        return (string) config('qr.assistant_key') !== '';
    }

    /**
     * Valida la conversación que manda el navegador: [{role: 'user'|'assistant', content: string}, …], terminando en el usuario.
     * La usan el Asistente del panel y el chat del menú público (con sus propios límites).
     *
     * @return array{messages?: array, error?: string}
     */
    public static function validate(mixed $messages, int $maxMessages = self::MAX_MESSAGES, int $maxChars = self::MAX_CHARS): array
    {
        if (!is_array($messages) || !array_is_list($messages) || !$messages) return ['error' => 'Escribe tu pregunta.'];
        $messages = array_slice($messages, -$maxMessages);
        $out = [];
        foreach ($messages as $m) {
            $role = is_array($m) ? ($m['role'] ?? null) : null;
            $text = is_array($m) && is_string($m['content'] ?? null) ? trim($m['content']) : '';
            if (!in_array($role, ['user', 'assistant'], true) || $text === '') return ['error' => 'La conversación no es válida.'];
            if (mb_strlen($text) > $maxChars) return ['error' => 'El mensaje es muy largo (máximo ' . $maxChars . ' caracteres).'];
            $out[] = ['role' => $role, 'content' => $text];
        }
        while ($out && $out[0]['role'] !== 'user') array_shift($out);   // la API pide que empiece el usuario
        if (!$out || end($out)['role'] !== 'user') return ['error' => 'Escribe tu pregunta.'];
        return ['messages' => $out];
    }

    /**
     * Contesta el último mensaje. Cada herramienta que use queda en el Registro de actividad (actor «mcp», acción «consulta»).
     *
     * @return array{reply: string, tools: string[]}
     */
    public function answer(Request $req, array $messages): array
    {
        $tools = ToolRunner::definitions();
        $used = [];
        for ($round = 0; $round <= self::MAX_ROUNDS; $round++) {
            // Varias vueltas con Claude pasan de los 30 s que PHP deja por defecto: el reloj se reinicia en cada vuelta
            set_time_limit(self::ROUND_SECONDS);
            $res = $this->send([
                'maxTokens' => self::MAX_TOKENS,
                'model' => (string) config('qr.assistant_model'),
                'system' => self::system(),
                'messages' => $messages,
                'tools' => $tools,
                'outputConfig' => ['effort' => 'medium'],
            ]);

            if ($res->stopReason === 'refusal') return ['reply' => 'No puedo ayudarte con eso.', 'tools' => $used];
            if ($res->stopReason !== 'tool_use') {
                $reply = self::text($res);
                if ($res->stopReason === 'max_tokens') $reply .= "\n\n(La respuesta quedó incompleta; pregunta algo más concreto.)";
                return ['reply' => $reply !== '' ? $reply : 'No tengo una respuesta para eso.', 'tools' => $used];
            }
            if ($round === self::MAX_ROUNDS) break;

            // Ejecuta todas las herramientas que pidió y devuelve todos los resultados en un solo mensaje
            $results = [];
            foreach ($res->content as $block) {
                if (!$block instanceof BetaToolUseBlock) continue;
                $args = is_array($block->input) ? $block->input : [];
                $r = ToolRunner::run($block->name, $args);
                Activity::log($req, 'mcp', 'consulta', null, 'Asistente · ' . ToolRunner::describe($block->name, $args));
                $used[] = $block->name;
                $results[] = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => $r['text'], 'isError' => $r['error']];
            }
            $messages[] = ['role' => 'assistant', 'content' => $res->content];   // completo, sin quitar nada
            $messages[] = ['role' => 'user', 'content' => $results];
        }
        return ['reply' => 'No pude terminar la consulta. Intenta preguntarlo de otra forma.', 'tools' => $used];
    }

    /** Llamada a la API de Claude (en las pruebas se reemplaza por una respuesta fija) */
    protected function send(array $params): BetaMessage
    {
        $client = new Client(
            apiKey: (string) config('qr.assistant_key'),
            // tiempo máximo por intento y un solo reintento si falla la conexión o Claude está saturado
            requestOptions: ['transporter' => new HttpClient(['timeout' => self::TIMEOUT, 'connect_timeout' => 10]), 'maxRetries' => 1],
        );
        return $client->beta->messages->create(
            ...$params,
            // Si el modelo declina por sus filtros de seguridad, la API reintenta con el modelo de respaldo que ella elija
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    }

    private static function text(BetaMessage $res): string
    {
        $parts = [];
        foreach ($res->content as $block) {
            if ($block->type === 'text') $parts[] = $block->text;
        }
        return trim(implode("\n\n", $parts));
    }

    private static function system(): string
    {
        $today = Carbon::now('America/Monterrey')->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY');
        return <<<TXT
        Eres el Asistente del panel de un negocio de códigos QR dinámicos y placas NFC. Le contestas al dueño del negocio, en español de México.
        Hoy es {$today}.

        Reglas:
        - Solo puedes consultar, con las herramientas que tienes. No puedes crear, cambiar ni borrar nada: si te lo piden, explica en qué sección del panel se hace.
        - Usa las herramientas para cualquier dato del negocio: tienes el resumen general, clientes, códigos, escaneos, cobranza, registro de actividad, inventario y reportes.
          Para preguntas generales o de «cuántos», empieza por resumen_negocio; combina varias herramientas si hace falta.
        - Nunca inventes cifras, nombres ni enlaces: si ninguna herramienta da ese dato, dilo con claridad.
        - Si la pregunta se puede entender de dos formas (por ejemplo «clientes activos»), contesta con la más común y aclara en una línea qué contaste.
        - Si una herramienta devuelve varios clientes posibles, pregunta cuál.
        - Contesta breve y directo. Los enlaces van completos, tal como los da la herramienta.
        - No uses tablas ni encabezados; usa listas cortas con guiones solo cuando ayuden.
        TXT;
    }
}
