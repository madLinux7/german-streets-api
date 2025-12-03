<?php

use JetBrains\PhpStorm\NoReturn;

class JsonResponse {
    #[NoReturn]
    public static function success($data, int $code = 200): void
    {
        http_response_code($code);
        echo json_encode([
            'success' => true,
            'data' => $data
        ]);
        exit;
    }

    #[NoReturn]
    public static function error(string $message, int $code = 400): void
    {
        http_response_code($code);
        echo json_encode([
            'success' => false,
            'error' => $message
        ]);
        exit;
    }
}