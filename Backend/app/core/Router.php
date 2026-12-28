<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight regex-based REST router supporting path parameters and middleware.
 */
class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable, middleware: array}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler, array $middleware = []): self
    {
        $normalizedPattern = '/' . trim($pattern, '/');
        if ($normalizedPattern === '//') {
            $normalizedPattern = '/';
        }

        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $matches): string {
                return '(?P<' . $matches[1] . '>[^/]+)';
            },
            $normalizedPattern
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalizedPattern,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];

        return $this;
    }

    public function get(string $pattern, callable $handler, array $middleware = []): self
    {
        return $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, callable $handler, array $middleware = []): self
    {
        return $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, callable $handler, array $middleware = []): self
    {
        return $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function patch(string $pattern, callable $handler, array $middleware = []): self
    {
        return $this->add('PATCH', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, callable $handler, array $middleware = []): self
    {
        return $this->add('DELETE', $pattern, $handler, $middleware);
    }

    /**
     * Dispatches the incoming request to the first matching route.
     * Distinguishes between 404 Not Found and 405 Method Not Allowed.
     */
    public function dispatch(Request $request): void
    {
        $path = $request->getPath();
        $method = $request->getMethod();
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = rawurldecode($value);
                }
            }
            $request->setParams($params);

            foreach ($route['middleware'] as $middlewareHandler) {
                $middlewareHandler($request);
            }

            ($route['handler'])($request);
            return;
        }

        if ($allowedMethods !== []) {
            $allowedUnique = array_unique($allowedMethods);
            header('Allow: ' . implode(', ', $allowedUnique));
            throw new AppException(
                'HTTP method ' . $method . ' is not allowed for this endpoint.',
                405,
                ['allowed_methods' => array_values($allowedUnique)]
            );
        }

        throw AppException::notFound('API endpoint not found.');
    }
}
