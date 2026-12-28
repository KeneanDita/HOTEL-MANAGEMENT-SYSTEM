<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Typed HTTP exception for predictable REST API error responses.
 */
class AppException extends RuntimeException
{
    private int $statusCode;
    private mixed $errorData;

    public function __construct(string $message, int $statusCode = 400, mixed $errorData = null)
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
        $this->errorData = $errorData;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrorData(): mixed
    {
        return $this->errorData;
    }

    public static function badRequest(string $message, mixed $data = null): self
    {
        return new self($message, 400, $data);
    }

    public static function unauthorized(string $message = 'Authentication required.'): self
    {
        return new self($message, 401);
    }

    public static function forbidden(string $message = 'You do not have permission to perform this action.'): self
    {
        return new self($message, 403);
    }

    public static function notFound(string $message = 'Resource not found.'): self
    {
        return new self($message, 404);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public static function validation(string $message, array $errors = []): self
    {
        return new self($message, 422, $errors === [] ? null : ['errors' => $errors]);
    }
}
