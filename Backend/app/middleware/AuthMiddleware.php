<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\AppException;
use App\Core\Request;
use App\Models\User;

/**
 * Ensures the request has a valid, active PHP session backed by an active DB user.
 */
class AuthMiddleware
{
    private User $userModel;
    private int $sessionLifetime;

    public function __construct(User $userModel, int $sessionLifetime = 7200)
    {
        $this->userModel = $userModel;
        $this->sessionLifetime = $sessionLifetime;
    }

    /**
     * Callable middleware: rejects unauthenticated requests with 401.
     */
    public function requireAuth(): callable
    {
        return function (Request $request): void {
            $user = $this->resolveSessionUser();
            if ($user === null) {
                throw AppException::unauthorized('Authentication required. Please log in.');
            }
            $request->setUser($user);
        };
    }

    /**
     * Callable middleware: attaches user if authenticated, otherwise leaves null.
     */
    public function optionalAuth(): callable
    {
        return function (Request $request): void {
            $request->setUser($this->resolveSessionUser());
        };
    }

    private function resolveSessionUser(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        // Enforce server-side idle session timeout
        $now = time();
        $lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
        if (($now - $lastActivity) > $this->sessionLifetime) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            return null;
        }

        $userId = (int) $_SESSION['user_id'];
        $user = $this->userModel->findPublicById($userId);

        if ($user === null || $user['status'] !== 'active') {
            $_SESSION = [];
            return null;
        }

        $_SESSION['last_activity'] = $now;
        $_SESSION['user_role'] = $user['role'];

        return $user;
    }
}
