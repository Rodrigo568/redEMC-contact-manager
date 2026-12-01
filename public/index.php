<?php

declare(strict_types=1);

use App\Controller\HealthController;

require dirname(__DIR__) . '/vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('X-Content-Type-Options: nosniff');
if ($path === '/' || $path === '/health') {
    if ($method !== 'GET') {
        header('Allow: GET');
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(405);
        echo '{"message":"Method not allowed"}';
        return;
    }
    if ($path === '/health') {
        (new HealthController())->show();
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Contact Manager</title><main><h1>Contact Manager</h1><p>Entorno inicial de desarrollo.</p><p><a href="/health">Estado del servicio</a></p></main></html>';
    return;
}
header('Content-Type: application/json; charset=utf-8');
http_response_code(404);
echo '{"message":"Not found"}';
