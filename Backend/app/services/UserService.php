<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Validator;
use App\Models\Hotel;
use App\Models\User;

/**
 * Admin user management and manager-to-hotel assignment logic.
 */
class UserService
{
    private const ALLOWED_ROLES = ['admin', 'manager', 'customer'];
    private const ALLOWED_STATUSES = ['active', 'inactive', 'suspended'];

    private User $userModel;
    private Hotel $hotelModel;

    public function __construct(User $userModel, Hotel $hotelModel)
    {
        $this->userModel = $userModel;
        $this->hotelModel = $hotelModel;
    }

    public function list(array $query, array $pagination): array
    {
        $filters = [
            'role' => !empty($query['role']) ? (string) $query['role'] : null,
            'status' => !empty($query['status']) ? (string) $query['status'] : null,
            'search' => !empty($query['q']) ? trim((string) $query['q']) : (!empty($query['search']) ? trim((string) $query['search']) : null),
        ];

        return $this->userModel->list($filters, $pagination['per_page'], $pagination['offset']);
    }

    public function getById(int $id): array
    {
        $user = $this->userModel->findPublicById($id);
        if ($user === null) {
            throw AppException::notFound('User not found.');
        }

        $user['id'] = (int) $user['id'];
        if ($user['role'] === 'manager') {
            $user['assigned_hotels'] = $this->userModel->getAssignedHotels($id);
        }

        return $user;
    }

    public function create(array $input): array
    {
        $errors = [];
        $fullName = Validator::requireString($input, 'full_name', $errors, 2, 150, 'Full name');
        $email = Validator::requireEmail($input, 'email', $errors);
        $password = Validator::requirePassword($input, 'password', $errors, 8);
        $role = Validator::requireEnum($input, 'role', self::ALLOWED_ROLES, $errors, 'Role');
        $phone = Validator::optionalString($input, 'phone', $errors, 30, 'Phone');
        $address = Validator::optionalString($input, 'address', $errors, 255, 'Address');
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : 'active';

        Validator::assertNoErrors($errors);

        if ($this->userModel->emailExists($email)) {
            throw AppException::conflict('Email address is already registered.');
        }

        $id = $this->userModel->create([
            'full_name' => $fullName,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'phone' => $phone,
            'address' => $address,
            'status' => $status,
        ]);

        return $this->getById($id);
    }

    public function update(int $id, array $input, array $actingAdmin): array
    {
        $existing = $this->userModel->findPublicById($id);
        if ($existing === null) {
            throw AppException::notFound('User not found.');
        }

        $errors = [];
        $fullName = array_key_exists('full_name', $input)
            ? Validator::requireString($input, 'full_name', $errors, 2, 150, 'Full name')
            : $existing['full_name'];
        $email = array_key_exists('email', $input)
            ? Validator::requireEmail($input, 'email', $errors)
            : $existing['email'];
        $role = array_key_exists('role', $input)
            ? Validator::requireEnum($input, 'role', self::ALLOWED_ROLES, $errors, 'Role')
            : $existing['role'];
        $phone = array_key_exists('phone', $input)
            ? Validator::optionalString($input, 'phone', $errors, 30, 'Phone')
            : $existing['phone'];
        $address = array_key_exists('address', $input)
            ? Validator::optionalString($input, 'address', $errors, 255, 'Address')
            : $existing['address'];
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : $existing['status'];

        Validator::assertNoErrors($errors);

        if ((int) $actingAdmin['id'] === $id && ($role !== 'admin' || $status !== 'active')) {
            throw AppException::badRequest('You cannot remove your own admin role or deactivate your own account.');
        }

        if ($email !== $existing['email'] && $this->userModel->emailExists($email, $id)) {
            throw AppException::conflict('Another account already uses this email address.');
        }

        $this->userModel->updateByAdmin($id, [
            'full_name' => $fullName,
            'email' => $email,
            'role' => $role,
            'phone' => $phone,
            'address' => $address,
            'status' => $status,
        ]);

        // If user is no longer a manager, clear any hotel manager assignments
        if ($role !== 'manager' && $existing['role'] === 'manager') {
            $this->userModel->syncManagerHotels($id, []);
        }

        return $this->getById($id);
    }

    public function deleteOrDeactivate(int $id, string $mode, array $actingAdmin): array
    {
        $existing = $this->userModel->findPublicById($id);
        if ($existing === null) {
            throw AppException::notFound('User not found.');
        }

        if ((int) $actingAdmin['id'] === $id) {
            throw AppException::badRequest('You cannot delete or deactivate your own account.');
        }

        if ($mode === 'deactivate' || $this->userModel->hasBookings($id)) {
            $this->userModel->updateStatus($id, 'inactive');
            return [
                'action' => 'deactivated',
                'user' => $this->getById($id),
            ];
        }

        $this->userModel->delete($id);
        return [
            'action' => 'deleted',
            'id' => $id,
        ];
    }

    public function getAssignedHotels(int $userId): array
    {
        $user = $this->userModel->findPublicById($userId);
        if ($user === null) {
            throw AppException::notFound('User not found.');
        }
        if ($user['role'] !== 'manager') {
            throw AppException::badRequest('Only users with the manager role can have assigned hotels.');
        }

        return $this->userModel->getAssignedHotels($userId);
    }

    public function syncAssignedHotels(int $userId, array $input): array
    {
        $user = $this->userModel->findPublicById($userId);
        if ($user === null) {
            throw AppException::notFound('User not found.');
        }
        if ($user['role'] !== 'manager') {
            throw AppException::badRequest('Hotels can only be assigned to users with the manager role.');
        }

        $errors = [];
        $hotelIds = Validator::requireIntArray($input, 'hotel_ids', $errors, true);
        Validator::assertNoErrors($errors);

        if ($hotelIds !== []) {
            $existingIds = $this->hotelModel->findExistingIds($hotelIds);
            $missing = array_diff($hotelIds, $existingIds);
            if ($missing !== []) {
                throw AppException::validation('One or more hotel IDs do not exist.', [
                    'hotel_ids' => 'Unknown hotel ID(s): ' . implode(', ', $missing),
                ]);
            }
        }

        $this->userModel->syncManagerHotels($userId, $hotelIds);
        return $this->userModel->getAssignedHotels($userId);
    }
}
