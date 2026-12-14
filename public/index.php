<?php
declare(strict_types=1);

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($method === 'GET' && $path === '/api/health') {
    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Enrolment Sync API is running.',
    ]);

    exit;
}

http_response_code(404);

echo json_encode([
    'success' => false,
    'message' => 'Endpoint not found.',
]);