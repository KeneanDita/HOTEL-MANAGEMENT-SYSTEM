<?php

declare(strict_types=1);

/**
 * Router script for PHP's built-in development server:
 *   php -S localhost:8000 router.php
 *
 * Routes all /api/* requests to api/index.php and blocks direct access
 * to internal folders (config, app, database, docs, dotfiles).
 */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (str_starts_with($uri, '/api')) {
    require __DIR__ . '/api/index.php';
    return true;
}

header('Content-Type: application/json; charset=utf-8');
http_response_code(404);
echo json_encode([
    'success' => false,
    'message' => 'This server only exposes the Hotel Management REST API under /api.',
    'data' => null,
], JSON_UNESCAPED_SLASHES);
return true;
