<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\AppException;
use App\Core\Request;

/**
 * Enforces Role-Based Access Control (RBAC) on protected endpoints.
 */
class RoleMiddleware
{
    /**
     * Returns a middleware closure permitting only the listed roles.
     *
     * @param array<int, string> $allowedRoles
     */
    public static function allow(array $allowedRoles): callable
    {
        return static function (Request $request) use ($allowedRoles): void {
            $user = $request->getUser();
            if ($user === null) {
                throw AppException::unauthorized('Authentication required.');
            }

            $role = $user['role'] ?? '';
            if (!in_array($role, $allowedRoles, true)) {
                throw AppException::forbidden('You do not have permission to access this resource.');
            }
        };
    }
}
