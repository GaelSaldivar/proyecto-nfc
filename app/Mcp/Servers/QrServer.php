<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\InventarioTool;
use App\Mcp\Tools\ReporteClienteTool;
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
    . 'Usa enlace_reporte_cliente para el enlace del reporte mensual de un cliente (acepta el mes como «octubre», «el mes pasado» o «2026-10») '
    . 'e inventario para saber cuántas placas, chips NFC y stickers quedan y cuáles hay que reponer. '
    . 'Ninguna herramienta crea, cambia ni borra nada.')]
class QrServer extends Server
{
    protected array $tools = [
        ReporteClienteTool::class,
        InventarioTool::class,
    ];
}
