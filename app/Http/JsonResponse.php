<?php
namespace App\Http;

class JsonResponse
{
    public static function send(
        array $data,
        int $status = 200
    ): never {
        http_response_code($status);

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        );

        exit;
    }

    public static function error(
        string $message,
        int $status = 400
    ): never {
        self::send([
            'error' => true,
            'message' => $message,
        ], $status);
    }
}
