<?php

declare(strict_types=1);

/**
 * Loads environment variables from a .env file if present, without overwriting
 * variables already set in the server environment.
 */
function loadEnvFile(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $separatorPos = strpos($trimmed, '=');
        if ($separatorPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $separatorPos));
        $value = trim(substr($trimmed, $separatorPos + 1));

        if ($key === '') {
            continue;
        }

        // Strip surrounding quotes if present
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

$rootPath = dirname(__DIR__);
loadEnvFile($rootPath . '/.env');

/**
 * Helper to fetch an environment variable with a default fallback.
 */
function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }
    return $value;
}

$allowedOriginsRaw = (string) env(
    'CORS_ALLOWED_ORIGINS',
    'http://localhost:3000,http://localhost:5173,http://127.0.0.1:5500,http://localhost:5500,http://localhost:8080'
);
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', $allowedOriginsRaw))));

return [
    'app' => [
        'env' => (string) env('APP_ENV', 'production'),
        'debug' => filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        'timezone' => (string) env('APP_TIMEZONE', 'UTC'),
        'url' => rtrim((string) env('APP_URL', 'http://localhost:8000'), '/'),
    ],
    'db' => [
        'host' => (string) env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', 3306),
        'name' => (string) env('DB_NAME', 'hotel_management'),
        'user' => (string) env('DB_USER', 'root'),
        'pass' => (string) env('DB_PASS', ''),
        'charset' => (string) env('DB_CHARSET', 'utf8mb4'),
    ],
    'session' => [
        'name' => (string) env('SESSION_NAME', 'HMS_SESSION'),
        'lifetime' => max(300, (int) env('SESSION_LIFETIME', 7200)),
        'secure' => filter_var(env('SESSION_SECURE', 'false'), FILTER_VALIDATE_BOOLEAN),
        'samesite' => (string) env('SESSION_SAMESITE', 'Lax'),
    ],
    'cors' => [
        'allowed_origins' => $allowedOrigins,
    ],
    'uploads' => [
        'base_dir' => $rootPath . '/storage/uploads',
        'hotels_dir' => $rootPath . '/storage/uploads/hotels',
        'max_size_bytes' => (int) env('UPLOAD_MAX_SIZE_BYTES', 5 * 1024 * 1024),
        'allowed_mime_types' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ],
    ],
];
