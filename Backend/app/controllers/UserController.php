<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\AuthService;
use App\Services\UserService;

class UserController
{
    private UserService $userService;
    private AuthService $authService;

    public function __construct(UserService $userService, AuthService $authService)
    {
        $this->userService = $userService;
        $this->authService = $authService;
    }

    public function getProfile(Request $request): void
    {
        $user = $request->getUser();
        Response::success('Profile retrieved successfully.', $this->authService->me($user)['user']);
    }

    public function updateProfile(Request $request): void
    {
        $updated = $this->authService->updateProfile($request->getUser(), $request->getBody());
        Response::success('Profile updated successfully.', $updated);
    }

    public function changePassword(Request $request): void
    {
        $result = $this->authService->changePassword($request->getUser(), $request->getBody());
        header('X-CSRF-Token: ' . $result['csrf_token']);
        Response::success('Password changed successfully.', $result);
    }

    public function index(Request $request): void
    {
        $pagination = $request->pagination();
        $result = $this->userService->list($request->getQuery(), $pagination);
        Response::paginated(
            'Users retrieved successfully.',
            $result['items'],
            $result['total'],
            $pagination['page'],
            $pagination['per_page']
        );
    }

    public function show(Request $request): void
    {
        $user = $this->userService->getById($request->intParam('id'));
        Response::success('User retrieved successfully.', $user);
    }

    public function store(Request $request): void
    {
        $user = $this->userService->create($request->getBody());
        Response::created('User created successfully.', $user);
    }

    public function update(Request $request): void
    {
        $user = $this->userService->update($request->intParam('id'), $request->getBody(), $request->getUser());
        Response::success('User updated successfully.', $user);
    }

    public function destroy(Request $request): void
    {
        $mode = (string) ($request->query('mode', 'delete'));
        $result = $this->userService->deleteOrDeactivate($request->intParam('id'), $mode, $request->getUser());
        $message = $result['action'] === 'deactivated'
            ? 'User deactivated successfully.'
            : 'User deleted successfully.';
        Response::success($message, $result);
    }

    public function assignedHotels(Request $request): void
    {
        $hotels = $this->userService->getAssignedHotels($request->intParam('id'));
        Response::success('Assigned hotels retrieved successfully.', $hotels);
    }

    public function syncAssignedHotels(Request $request): void
    {
        $hotels = $this->userService->syncAssignedHotels($request->intParam('id'), $request->getBody());
        Response::success('Assigned hotels updated successfully.', $hotels);
    }
}
