<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Sends consistent JSON responses matching the project contract:
 *   { "success": bool, "message": string, "data": mixed }
 */
class Response
{
    public static function json(bool $success, string $message, mixed $data = null, int $statusCode = 200): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        exit;
    }

    public static function success(string $message, mixed $data = null, int $statusCode = 200): never
    {
        self::json(true, $message, $data, $statusCode);
    }

    public static function created(string $message, mixed $data = null): never
    {
        self::json(true, $message, $data, 201);
    }

    public static function error(string $message, int $statusCode = 400, mixed $data = null): never
    {
        self::json(false, $message, $data, $statusCode);
    }

    public static function paginated(
        string $message,
        array $items,
        int $total,
        int $page,
        int $perPage
    ): never {
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        self::success($message, [
            'items' => $items,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, $totalPages),
            ],
        ]);
    }
}
