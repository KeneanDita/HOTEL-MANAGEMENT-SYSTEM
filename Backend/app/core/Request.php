<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Encapsulates an incoming HTTP request (method, path, query, body, files, headers).
 */
class Request
{
    private string $method;
    private string $path;
    private array $query;
    private array $body;
    private array $files;
    private array $headers;
    private array $params = [];
    private ?array $user = null;

    public function __construct(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        array $files = [],
        array $headers = []
    ) {
        $this->method = strtoupper($method);
        $this->path = $path;
        $this->query = $query;
        $this->body = $body;
        $this->files = $files;
        $this->headers = $headers;
    }

    /**
     * Captures the current PHP superglobals into a Request instance.
     */
    public static function capture(): self
    {
        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($rawUri, PHP_URL_PATH) ?: '/';
        $path = '/' . trim($path, '/');

        // Normalize path when hosted inside a subdirectory (e.g. /hotel-management/api/hotels)
        $apiPos = strpos($path, '/api');
        if ($apiPos !== false) {
            $path = substr($path, $apiPos);
        }
        $path = $path === '' ? '/' : $path;
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }

        $headers = self::collectHeaders();
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $contentType = strtolower($headers['content-type'] ?? '');
        $body = [];

        if (str_contains($contentType, 'application/json')) {
            $rawInput = file_get_contents('php://input');
            if ($rawInput !== false && trim($rawInput) !== '') {
                $decoded = json_decode($rawInput, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    throw AppException::badRequest('Invalid JSON request payload.');
                }
                $body = $decoded;
            }
        } elseif (!empty($_POST)) {
            $body = $_POST;
        } elseif (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            $rawInput = file_get_contents('php://input');
            if ($rawInput !== false && trim($rawInput) !== '') {
                $decoded = json_decode($rawInput, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $body = $decoded;
                } elseif (str_contains($contentType, 'application/x-www-form-urlencoded')) {
                    parse_str($rawInput, $parsed);
                    if (is_array($parsed)) {
                        $body = $parsed;
                    }
                }
            }
        }

        // Allow POST with _method override (useful for multipart/form-data PUT/PATCH)
        if ($method === 'POST' && isset($body['_method'])) {
            $override = strtoupper((string) $body['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
                unset($body['_method']);
            }
        }

        return new self($method, $path, $_GET, $body, $_FILES, $headers);
    }

    private static function collectHeaders(): array
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            foreach (getallheaders() ?: [] as $name => $value) {
                $headers[strtolower($name)] = is_string($value) ? trim($value) : (string) $value;
            }
        } else {
            foreach ($_SERVER as $key => $value) {
                if (str_starts_with($key, 'HTTP_')) {
                    $name = strtolower(str_replace('_', '-', substr($key, 5)));
                    $headers[$name] = is_string($value) ? trim($value) : (string) $value;
                }
            }
            if (isset($_SERVER['CONTENT_TYPE'])) {
                $headers['content-type'] = trim((string) $_SERVER['CONTENT_TYPE']);
            }
        }
        return $headers;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getQuery(): array
    {
        return $this->query;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function getBody(): array
    {
        return $this->body;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function intParam(string $key): int
    {
        $value = $this->params[$key] ?? null;
        if ($value === null || !ctype_digit((string) $value) || (int) $value < 1) {
            throw AppException::badRequest("Invalid route parameter '{$key}'.");
        }
        return (int) $value;
    }

    public function setUser(?array $user): void
    {
        $this->user = $user;
    }

    public function getUser(): ?array
    {
        return $this->user;
    }

    public function pagination(int $defaultPerPage = 15, int $maxPerPage = 100): array
    {
        $page = max(1, (int) ($this->query['page'] ?? 1));
        $perPage = (int) ($this->query['per_page'] ?? $defaultPerPage);
        $perPage = max(1, min($maxPerPage, $perPage));
        $offset = ($page - 1) * $perPage;

        return [
            'page' => $page,
            'per_page' => $perPage,
            'offset' => $offset,
        ];
    }
}
