<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Services\AuthService;

class AuthController
{
    private AuthService $authService;

    public function __construct(AuthService $authService)
    {
        $this->authService = $authService;
    }

    public function register(Request $request): void
    {
        $result = $this->authService->register($request->getBody());
        header('X-CSRF-Token: ' . $result['csrf_token']);
        Response::created('User registered successfully.', $result);
    }

    public function login(Request $request): void
    {
        $result = $this->authService->login($request->getBody());
        header('X-CSRF-Token: ' . $result['csrf_token']);
        Response::success('Login successful.', $result);
    }

    public function logout(Request $request): void
    {
        $this->authService->logout();
        Response::success('Logged out successfully.');
    }

    public function me(Request $request): void
    {
        $result = $this->authService->me($request->getUser());
        header('X-CSRF-Token: ' . $result['csrf_token']);
        Response::success('Authenticated user retrieved successfully.', $result);
    }

    public function csrf(Request $request): void
    {
        $token = Csrf::token();
        header('X-CSRF-Token: ' . $token);
        Response::success('CSRF token retrieved successfully.', ['csrf_token' => $token]);
    }
}
