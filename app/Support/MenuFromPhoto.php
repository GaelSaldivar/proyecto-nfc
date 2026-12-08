<?php

namespace App\Support;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Core\Exceptions\ServiceUnavailableException;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Menú desde foto: manda la(s) foto(s) de un menú impreso a Claude y devuelve un borrador con el formato del menú
 * (secciones → platillos con nombre, descripción, precio o tamaños y etiquetas). No guarda nada: el borrador lo limpia
 * MenuDraft y el dueño lo revisa en el editor antes de tocar «Guardar menú».
 * Al modelo solo se le manda la imagen y las instrucciones; ningún dato del cliente ni del código.
 */
class MenuFromPhoto
{
    public const MAX_PHOTOS = 5;
    public const MAX_MB = 3;                // igual que las fotos del menú
    private const TIMEOUT = 90;             // segundos por intento
    private const MAX_TOKENS = 16000;

    public static function enabled(): bool
    {
        return (string) config('qr.assistant_key') !== '';
    }

    /**
     * POST …/menu/from-photo (panel y cliente): fotos → borrador limpio para el editor. No guarda nada.
     * Respuesta: {menu: {sections}, warnings} o {error} con su código HTTP.
     */
    public function handle(Request $req, object $qr, string $actor): JsonResponse
    {
        if (!self::enabled()) return Respond::error('«Cargar desde foto» está apagado: falta la llave ANTHROPIC_API_KEY en el archivo .env.', 503);
        if (!Limits::allow('MENU_AI_LIMITER', (string) $qr->code)) return Respond::error('Espera un minuto antes de leer otra foto.', 429);
        $v = self::images($req->file('photos'));
        if (isset($v['error'])) return Respond::error($v['error'], 400);
        $daily = (int) config('qr.menu_photo_daily');
        if (Limits::increment("menuai:{$qr->code}:" . substr(Util::now(), 0, 10)) > $daily) {
            return Respond::error("Llegaste al máximo de {$daily} lecturas de fotos por día para este código. Intenta mañana.", 429);
        }
        $mode = $req->input('mode') === 'catalogo' ? 'catalogo' : 'menu';

        // Claude tarda más de los 30 s que PHP deja por defecto: le damos lo que puede durar la llamada (intento + reintento)
        set_time_limit(2 * self::TIMEOUT + 30);
        $t = microtime(true);
        try {
            $r = $this->read($v['images'], $mode);
        } catch (MenuBad $e) {
            return Respond::error($e->getMessage(), 422);
        } catch (AuthenticationException|PermissionDeniedException $e) {
            return Respond::error('La llave ANTHROPIC_API_KEY no es válida o no tiene acceso. Revísala en el archivo .env.', 503);
        } catch (RateLimitException $e) {
            return Respond::error('Se alcanzó el límite de consultas de la cuenta de Claude. Intenta en unos minutos.', 429);
        } catch (OverloadedException|ServiceUnavailableException|InternalServerException $e) {
            return Respond::error('El servicio que lee las fotos está saturado. Intenta de nuevo en un rato.', 503);
        } catch (APIConnectionException $e) {
            return Respond::error('No hubo conexión para leer la foto (o tardó demasiado). Intenta de nuevo.', 502);
        } catch (APIException $e) {
            report($e);
            return Respond::error('No se pudo leer la foto. Intenta de nuevo.', 502);
        }
        $secs = round(microtime(true) - $t, 1);

        $c = MenuDraft::clean($r['menu'], $mode);
        $u = $r['usage'];
        $count = $c['count'] ?? 0;
        Activity::log($req, $actor, 'menu-foto', (string) $qr->code, count($v['images']) . ' foto(s) → ' . $count . ' ' . ($mode === 'catalogo' ? 'productos' : 'platillos')
            . " · {$secs} s · {$u['input']}+{$u['output']} tokens · ~US\$" . number_format(self::costUsd($u), 3));
        if (isset($c['error'])) return Respond::error($c['error'], 422);

        $warnings = array_slice(array_values(array_unique(array_merge($r['warnings'], $c['warnings']))), 0, 20);
        return Respond::json(['menu' => ['sections' => $c['sections']], 'warnings' => array_map(fn ($w) => mb_substr($w, 0, 300), $warnings)]);
    }

    /**
     * Revisa las fotos por su contenido real (JPG, PNG o WebP) y les quita los datos ocultos (ubicación, cámara…).
     *
     * @param  mixed  $files  lo que llega en photos[]
     * @return array{images?: list<array{type: string, bytes: string}>, error?: string}
     */
    public static function images(mixed $files): array
    {
        $files = $files instanceof UploadedFile ? [$files] : (is_array($files) ? array_values($files) : []);
        if (!$files) return ['error' => 'Elige una foto de tu menú.'];
        if (count($files) > self::MAX_PHOTOS) return ['error' => 'Sube hasta ' . self::MAX_PHOTOS . ' fotos a la vez.'];
        $out = [];
        foreach ($files as $f) {
            if (!$f instanceof UploadedFile || !$f->isValid() || !$f->getSize()) return ['error' => 'No se pudo recibir una de las fotos. Intenta de nuevo.'];
            if ($f->getSize() > self::MAX_MB * 1048576) return ['error' => 'Cada foto puede pesar hasta ' . self::MAX_MB . ' MB.'];
            $bytes = (string) file_get_contents($f->getRealPath());
            $type = Util::sniffType($bytes);
            if (!$type || $type === 'application/pdf') return ['error' => 'Las fotos deben ser JPG, PNG o WebP.'];
            $out[] = ['type' => $type, 'bytes' => ImageMeta::strip($bytes, $type)];
        }
        return ['images' => $out];
    }

    /**
     * Lee el menú de las fotos.
     *
     * @param  list<array{type: string, bytes: string}>  $images
     * @return array{menu: array{sections: array}, warnings: list<string>, usage: array{input: int, output: int}}
     *
     * @throws MenuBad con un mensaje para el usuario cuando la lectura no sirve
     */
    public function read(array $images, string $mode = 'menu'): array
    {
        $content = [];
        foreach ($images as $i => $img) {
            if (count($images) > 1) $content[] = ['type' => 'text', 'text' => 'Hoja ' . ($i + 1) . ' de ' . count($images) . ':'];
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $img['type'], 'data' => base64_encode($img['bytes'])]];
        }
        $content[] = ['type' => 'text', 'text' => $mode === 'catalogo' ? 'Lee este catálogo o lista de precios.' : 'Lee este menú.'];

        $res = $this->send([
            'maxTokens' => self::MAX_TOKENS,
            'model' => (string) config('qr.menu_photo_model'),
            'system' => self::system($mode),
            'messages' => [['role' => 'user', 'content' => $content]],
            'outputConfig' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
        ]);

        if ($res->stopReason === 'refusal') throw new MenuBad('No se pudo leer esa foto. Prueba con otra foto del menú.');
        if ($res->stopReason === 'max_tokens') throw new MenuBad('El menú es muy largo para leerlo de una vez. Sube menos hojas por vez.');
        $text = '';
        foreach ($res->content as $block) {
            if ($block->type === 'text') { $text .= $block->text; }
        }
        $data = json_decode($text, true);
        if (!is_array($data) || !is_array($data['sections'] ?? null)) throw new MenuBad('No se pudo leer la foto. Intenta de nuevo.');

        return [
            'menu' => ['sections' => $data['sections']],
            'warnings' => array_values(array_filter(array_map(fn ($w) => is_string($w) ? trim($w) : '', is_array($data['warnings'] ?? null) ? $data['warnings'] : []))),
            'usage' => ['input' => (int) ($res->usage->inputTokens ?? 0), 'output' => (int) ($res->usage->outputTokens ?? 0)],
        ];
    }

    /** Costo aproximado en dólares de una lectura (precios de Claude Opus 5.5: $4 entrada y $20 salida por millón) */
    public static function costUsd(array $usage): float
    {
        return round(($usage['input'] ?? 0) * 4 / 1e6 + ($usage['output'] ?? 0) * 20 / 1e6, 4);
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

    /** Formato de salida: el mismo del menú del proyecto */
    private static function schema(): array
    {
        $price = ['anyOf' => [['type' => 'number'], ['type' => 'null']]];
        $str = ['type' => 'string'];
        return [
            'type' => 'object',
            'properties' => [
                'sections' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => $str,
                        'description' => $str,
                        'items' => ['type' => 'array', 'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => $str,
                                'description' => $str,
                                'price' => $price,
                                'variants' => ['type' => 'array', 'items' => [
                                    'type' => 'object',
                                    'properties' => ['label' => $str, 'price' => $price],
                                    'required' => ['label', 'price'],
                                    'additionalProperties' => false,
                                ]],
                                'tags' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(Menu::TAGS)]],
                            ],
                            'required' => ['name', 'description', 'price', 'variants', 'tags'],
                            'additionalProperties' => false,
                        ]],
                    ],
                    'required' => ['name', 'description', 'items'],
                    'additionalProperties' => false,
                ]],
                'warnings' => ['type' => 'array', 'items' => $str],
            ],
            'required' => ['sections', 'warnings'],
            'additionalProperties' => false,
        ];
    }

    private static function system(string $mode): string
    {
        $what = $mode === 'catalogo' ? 'un catálogo o lista de precios de un negocio (productos o servicios)' : 'el menú de un restaurante, cafetería o bar';
        $tags = implode(', ', array_keys(Menu::TAGS));
        return <<<TXT
        Recibes una o varias fotos de {$what} en México. Pásalo tal cual a datos: secciones y, dentro de cada una, sus platillos o productos.

        Reglas:
        - Copia los nombres y descripciones como están escritos, en español; corrige solo letras que claramente se leyeron mal. No traduzcas ni inventes platillos.
        - Las secciones van en el orden en que aparecen. Si un platillo no tiene sección visible, ponlo en una sección llamada «Platillos» (o «Productos» si es un catálogo).
        - Precio: número en pesos, sin signo ni comas de miles (por ejemplo 1500 o 89.5). Si un precio no se alcanza a leer o no está, pon null. Nunca adivines un precio.
        - Si un platillo tiene tamaños o presentaciones con precio propio (por ejemplo Chico / Grande, Media orden / Orden), ponlos en variants con su precio y deja price en null.
        - Etiquetas: usa solo estas ({$tags}) y solo cuando la foto lo diga claramente (por ejemplo un chile para picante o la palabra «vegano»).
        - Si la foto está borrosa, cortada, chueca o algo no se lee, sigue con lo que sí se lee y explica brevemente en warnings qué faltó (por ejemplo: «No se leyó el precio de Refresco»).
        - Si la imagen no es un menú, deja sections vacío y explica en warnings qué se ve.
        TXT;
    }
}
