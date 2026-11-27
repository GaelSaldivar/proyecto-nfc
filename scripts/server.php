<?php
// Enrutador para el servidor de desarrollo de PHP:
//   php -d upload_max_filesize=25M -d post_max_size=26M -S 127.0.0.1:8000 -t public scripts/server.php
// Sirve los archivos de public/ tal cual y manda todo lo demás a Laravel.
$public = dirname(__DIR__) . '/public';
chdir($public);
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
if ($uri !== '/' && is_file($public . $uri)) return false;
require $public . '/index.php';
