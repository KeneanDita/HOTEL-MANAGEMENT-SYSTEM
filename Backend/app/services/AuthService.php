<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Models\User;

/**
 * Handles registration, login, logout, session security, profile & password updates.
 */
class AuthService
{
    private User $userModel;

    public function __construct(User $userModel)
    {
        $this->userModel = $userModel;
    }

    public function register(array $input): array
    {
        $errors = [];
        $fullName = Validator::requireString($input, 'full_name', $errors, 2, 150, 'Full name');
        $email = Validator::requireEmail($input, 'email', $errors);
        $password = Validator::requirePassword($input, 'password', $errors, 8);
        $phone = Validator::optionalString($input, 'phone', $errors, 30, 'Phone');
        $address = Validator::optionalString($input, 'address', $errors, 255, 'Address');

        if (isset($input['password_confirmation']) && $password !== (string) $input['password_confirmation']) {
            $errors['password_confirmation'] = 'Password confirmation does not match.';
        }

        Validator::assertNoErrors($errors);

        if ($this->userModel->emailExists($email)) {
            throw AppException::conflict('An account with this email address already exists.');
        }

        // Security: self-registration ALWAYS creates a customer account (prevents role escalation)
        $userId = $this->userModel->create([
            'full_name' => $fullName,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'customer',
            'phone' => $phone,
            'address' => $address,
            'status' => 'active',
        ]);

        $user = $this->userModel->findPublicById($userId);
        $csrfToken = $this->establishSession($user);

        return [
            'user' => $this->enrichUser($user),
            'csrf_token' => $csrfToken,
        ];
    }

    public function login(array $input): array
    {
        $errors = [];
        $email = Validator::requireEmail($input, 'email', $errors);
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        Validator::assertNoErrors($errors);

        $userRow = $this->userModel->findByEmail($email);
        if ($userRow === null || !password_verify($password, $userRow['password_hash'])) {
            throw AppException::unauthorized('Invalid email or password.');
        }

        if ($userRow['status'] !== 'active') {
            throw AppException::forbidden('Your account is not active. Please contact an administrator.');
        }

        // Rehash password transparently if PHP's default algorithm/cost changes
        if (password_needs_rehash($userRow['password_hash'], PASSWORD_DEFAULT)) {
            $this->userModel->updatePassword((int) $userRow['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        unset($userRow['password_hash']);
        $csrfToken = $this->establishSession($userRow);

        return [
            'user' => $this->enrichUser($userRow),
            'csrf_token' => $csrfToken,
        ];
    }

    public function logout(): void
    {
        Csrf::clear();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function me(array $currentUser): array
    {
        return [
            'user' => $this->enrichUser($currentUser),
            'csrf_token' => Csrf::token(),
        ];
    }

    public function updateProfile(array $currentUser, array $input): array
    {
        $errors = [];
        $fullName = array_key_exists('full_name', $input)
            ? Validator::requireString($input, 'full_name', $errors, 2, 150, 'Full name')
            : $currentUser['full_name'];
        $phone = array_key_exists('phone', $input)
            ? Validator::optionalString($input, 'phone', $errors, 30, 'Phone')
            : $currentUser['phone'];
        $address = array_key_exists('address', $input)
            ? Validator::optionalString($input, 'address', $errors, 255, 'Address')
            : $currentUser['address'];

        Validator::assertNoErrors($errors);

        $this->userModel->updateProfile((int) $currentUser['id'], [
            'full_name' => $fullName,
            'phone' => $phone,
            'address' => $address,
        ]);

        $updated = $this->userModel->findPublicById((int) $currentUser['id']);
        return $this->enrichUser($updated);
    }

    public function changePassword(array $currentUser, array $input): array
    {
        $errors = [];
        $currentPassword = isset($input['current_password']) && is_string($input['current_password'])
            ? $input['current_password']
            : '';
        if ($currentPassword === '') {
            $errors['current_password'] = 'Current password is required.';
        }

        $newPassword = Validator::requirePassword($input, 'new_password', $errors, 8);
        if (isset($input['new_password_confirmation']) && $newPassword !== (string) $input['new_password_confirmation']) {
            $errors['new_password_confirmation'] = 'New password confirmation does not match.';
        }
        if ($currentPassword !== '' && $newPassword !== '' && $currentPassword === $newPassword) {
            $errors['new_password'] = 'New password must be different from your current password.';
        }
        Validator::assertNoErrors($errors);

        $userWithHash = $this->userModel->findByIdWithPassword((int) $currentUser['id']);
        if ($userWithHash === null || !password_verify($currentPassword, $userWithHash['password_hash'])) {
            throw AppException::badRequest('Current password is incorrect.');
        }

        $this->userModel->updatePassword(
            (int) $currentUser['id'],
            password_hash($newPassword, PASSWORD_DEFAULT)
        );

        // Rotate session ID & CSRF token after privilege-sensitive credential change
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        return [
            'csrf_token' => Csrf::rotate(),
        ];
    }

    private function establishSession(array $user): string
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['last_activity'] = time();

        return Csrf::rotate();
    }

    private function enrichUser(array $user): array
    {
        $user['id'] = (int) $user['id'];
        if ($user['role'] === 'manager') {
            $user['assigned_hotel_ids'] = $this->userModel->getAssignedHotelIds($user['id']);
        }
        return $user;
    }
}
