<?php

use App\Http\Middleware\McpAuth;
use App\Mcp\Servers\QrServer;
use Laravel\Mcp\Facades\Mcp;

/*
| Servidor MCP (solo consultas). Va fuera del grupo «qr» de routes/web.php porque los clientes MCP
| no mandan Origin de este sitio; McpAuth exige https y la llave MCP_SECRET (Authorization: Bearer …).
*/
Mcp::web('/mcp', QrServer::class)->middleware(McpAuth::class);
