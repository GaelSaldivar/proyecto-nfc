<?php

namespace App\Http\Controllers\Api;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Core\Exceptions\ServiceUnavailableException;
use App\Http\Controllers\Controller;
use App\Support\Assistant;
use App\Support\Limits;
use App\Support\Respond;
use App\Support\Util;
use Illuminate\Http\Request;

/** Sección «Asistente» del panel: preguntas en lenguaje normal, contestadas con las herramientas del MCP (solo consultas). */
class AssistantController extends Controller
{
    public function ask(Request $req, Assistant $assistant)
    {
        if (!Assistant::enabled()) return Respond::error('El Asistente está apagado: pon tu llave en ANTHROPIC_API_KEY dentro del archivo .env.', 503);
        if (!Limits::allow('ASSISTANT_LIMITER', 'assistant:' . Util::clientIp($req))) return Respond::error('Demasiadas preguntas seguidas. Espera un minuto.', 429);

        $v = Assistant::validate($this->body($req)['messages'] ?? null);
        if (isset($v['error'])) return Respond::error($v['error'], 400);

        try {
            return Respond::json($assistant->answer($req, $v['messages']));
        } catch (AuthenticationException|PermissionDeniedException $e) {
            return Respond::error('La llave ANTHROPIC_API_KEY no es válida o no tiene acceso. Revísala en el archivo .env.', 503);
        } catch (RateLimitException $e) {
            return Respond::error('Se alcanzó el límite de consultas de tu cuenta de Claude. Intenta en unos minutos.', 429);
        } catch (OverloadedException|ServiceUnavailableException|InternalServerException $e) {
            return Respond::error('Claude está saturado en este momento. Intenta de nuevo en un rato.', 503);
        } catch (APIConnectionException $e) {
            return Respond::error('No hubo conexión con Claude. Revisa el internet del servidor.', 502);
        } catch (APIException $e) {
            report($e);
            return Respond::error('El Asistente no pudo contestar. Intenta de nuevo.', 502);
        }
    }
}
