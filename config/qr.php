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

    // true en tu computadora: permite http y relaja la comprobación de origen para localhost
    'local' => (bool) env('QR_LOCAL', false),

    // Versiones de las librerías servidas desde public/vendor (para la caché del navegador)
    'vendor' => ['qrcode' => '1.4.4', 'jspdf' => '4.2.1'],
];
