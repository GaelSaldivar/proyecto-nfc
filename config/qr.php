<?php

// Configuración del sitio de QR dinámicos (todo se define en el archivo .env).
return [
    // Lo que va dentro de cada QR (tu dominio). No lo cambies después de imprimir.
    'base_url' => rtrim(env('QR_BASE_URL', env('APP_URL', 'http://localhost:8000')), '/'),

    // Usuario y contraseña del panel. QR_SESSION_SECRET firma sesiones y enlaces de reporte y cifra las
    // contraseñas de los clientes: si lo cambias, hay que generar contraseñas nuevas para los clientes.
    'admin_user' => env('ADMIN_USER', ''),
    'admin_password' => env('ADMIN_PASSWORD', ''),
    'session_secret' => env('QR_SESSION_SECRET', ''),

    // Llave del servidor MCP (/mcp, solo consultas). Distinta de ADMIN_PASSWORD y de QR_SESSION_SECRET, de 32 caracteres o más.
    // Vacía = el MCP está apagado. Cambiarla no afecta al panel ni a los enlaces de reporte.
    'mcp_secret' => env('MCP_SECRET', ''),

    // Asistente del panel: contesta con Claude usando las mismas herramientas del MCP (solo consultas).
    // Sin ANTHROPIC_API_KEY el Asistente está apagado; el resto del panel funciona igual.
    'assistant_key' => env('ANTHROPIC_API_KEY', ''),
    'assistant_model' => env('ASSISTANT_MODEL', 'claude-opus-5-5') ?: 'claude-opus-5-5',

    // Menú desde foto: la misma llave ANTHROPIC_API_KEY. Sin ella el botón «Cargar desde foto» responde que está apagado.
    // MENU_PHOTO_DAILY = lecturas por código al día (cada lectura cuesta; ver el detalle en el Registro de actividad).
    'menu_photo_model' => env('MENU_PHOTO_MODEL', 'claude-opus-5-5') ?: 'claude-opus-5-5',
    'menu_photo_daily' => max(1, (int) env('MENU_PHOTO_DAILY', 10)),

    // Chat de recomendaciones del menú público («¿Qué me recomiendas?»): la misma llave ANTHROPIC_API_KEY.
    // MENU_CHAT_DAILY = preguntas por código al día, entre todos los comensales (cada pregunta cuesta).
    'menu_chat_model' => env('MENU_CHAT_MODEL', 'claude-opus-5-5') ?: 'claude-opus-5-5',
    'menu_chat_daily' => max(1, (int) env('MENU_CHAT_DAILY', 200)),

    // «Escribir con IA» en el editor del menú: propone la descripción de un platillo. Misma llave.
    // MENU_DESCRIBE_DAILY = descripciones por código al día.
    'menu_describe_model' => env('MENU_DESCRIBE_MODEL', 'claude-opus-5-5') ?: 'claude-opus-5-5',
    'menu_describe_daily' => max(1, (int) env('MENU_DESCRIBE_DAILY', 100)),

    // true en tu computadora: permite http y relaja la comprobación de origen para localhost
    'local' => (bool) env('QR_LOCAL', false),

    // Versiones de las librerías servidas desde public/vendor (para la caché del navegador)
    'vendor' => ['qrcode' => '1.4.4', 'jspdf' => '4.2.1'],
];
