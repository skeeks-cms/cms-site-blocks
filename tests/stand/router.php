<?php
// Встроенный сервер PHP вместо nginx: файлы — как есть, остальное — в приложение.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__.'/frontend/web'.$path)) {
    return false;
}
// Сайт выбирается по домену, как за nginx: сам этот сервер называет себя 0.0.0.0.
$_SERVER['SERVER_NAME'] = preg_replace('~:\d+$~', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/frontend/web/index.php';
require __DIR__.'/frontend/web/index.php';
