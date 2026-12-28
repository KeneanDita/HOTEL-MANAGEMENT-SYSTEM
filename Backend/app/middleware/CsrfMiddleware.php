<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\AppException;
use App\Core\Request;
use App\Helpers\Csrf;

/**
 * Verifies the CSRF token on session-authenticated state-changing requests.
 */
class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public static function verify(): callable
    {
        return static function (Request $request): void {
            if (in_array($request->getMethod(), self::SAFE_METHODS, true)) {
                return;
            }

            // Read token from X-CSRF-Token header (preferred) or _csrf body field
            $token = $request->header('X-CSRF-Token')
                ?? ($request->input('_csrf') !== null ? (string) $request->input('_csrf') : null);

            if (!Csrf::verify($token)) {
                throw AppException::forbidden('Invalid or missing CSRF token.');
            }
        };
    }
}
