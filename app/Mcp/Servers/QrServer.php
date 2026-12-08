<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\ActividadTool;
use App\Mcp\Tools\ClientesTool;
use App\Mcp\Tools\CobranzaTool;
use App\Mcp\Tools\CodigosTool;
use App\Mcp\Tools\EscaneosTool;
use App\Mcp\Tools\InventarioTool;
use App\Mcp\Tools\ReporteClienteTool;
use App\Mcp\Tools\ResumenNegocioTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Servidor MCP de QR dinámicos (ruta /mcp, ver routes/ai.php).
 * Reglas: solo consultas (ninguna herramienta crea, cambia ni borra), y nunca devuelve contraseñas,
 * sesiones ni datos bancarios de las tarjetas digitales.
 */
#[Name('QR dinámicos')]
#[Version('1.0.0')]
#[Instructions('Consultas de solo lectura del negocio de QR dinámicos y placas NFC. '
    . 'Usa resumen_negocio para totales y preguntas generales («¿cuántos clientes activos tengo?», «¿cómo va el negocio?»), '
    . 'clientes para la lista o los datos de un cliente, codigos para buscar o listar códigos, escaneos para estadísticas de lecturas, '
    . 'cobranza para planes, adeudos y pagos, actividad para el Registro de actividad, inventario para placas, chips NFC y stickers, '
    . 'y enlace_reporte_cliente para el enlace del reporte mensual de un cliente (acepta el mes como «octubre», «el mes pasado» o «2026-10»). '
    . 'Ninguna herramienta crea, cambia ni borra nada, ni devuelve contraseñas, sesiones o datos bancarios.')]
class QrServer extends Server
{
    protected array $tools = [
        ReporteClienteTool::class,
        InventarioTool::class,
        ResumenNegocioTool::class,
        ClientesTool::class,
        CodigosTool::class,
        EscaneosTool::class,
        CobranzaTool::class,
        ActividadTool::class,
    ];
}
