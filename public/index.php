<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\Connection;
use App\Http\ImportController;
use App\Http\JsonResponse;
// use Throwable;

header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
    $method = $_SERVER['REQUEST_METHOD'];

    if ($path === '/api/health' && $method === 'GET') {
        JsonResponse::send([
            'status' => 'ok',
            'service' => 'enrolment-sync-api',
        ]);
    }

    $controller = new ImportController(Connection::get());

    if (
        $path === '/api/imports/preview' &&
        $method === 'POST'
    ) {
        $controller->preview();
    }

    if (
        $path === '/api/imports' &&
        $method === 'GET'
    ) {
        $controller->index();
    }

    if (
        preg_match(
            '#^/api/imports/([0-9a-f-]+)/apply$#i',
            $path,
            $matches
        ) &&
        $method === 'POST'
    ) {
        $controller->apply($matches[1]);
    }

    if (
        preg_match(
            '#^/api/imports/([0-9a-f-]+)/rejects$#i',
            $path,
            $matches
        ) &&
        $method === 'GET'
    ) {
        $controller->rejects($matches[1]);
    }

    if (
        preg_match(
            '#^/api/imports/([0-9a-f-]+)$#i',
            $path,
            $matches
        ) &&
        $method === 'GET'
    ) {
        $controller->show($matches[1]);
    }

    JsonResponse::error('API endpoint not found.', 404);
} catch (Throwable $e) {
    JsonResponse::error(
        'Internal server error: ' . $e->getMessage(),
        500
    );
}
