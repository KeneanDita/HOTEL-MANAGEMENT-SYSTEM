<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\FileUploader;
use App\Helpers\Validator;
use App\Models\Amenity;
use App\Models\Hotel;
use App\Models\User;

/**
 * Business logic for hotels, image upload lifecycle, manager assignments, and RBAC checks.
 */
class HotelService
{
    private const ALLOWED_STATUSES = ['active', 'inactive'];

    private Hotel $hotelModel;
    private Amenity $amenityModel;
    private User $userModel;
    private FileUploader $uploader;

    public function __construct(
        Hotel $hotelModel,
        Amenity $amenityModel,
        User $userModel,
        FileUploader $uploader
    ) {
        $this->hotelModel = $hotelModel;
        $this->amenityModel = $amenityModel;
        $this->userModel = $userModel;
        $this->uploader = $uploader;
    }

    public function list(array $query, array $pagination, ?array $user): array
    {
        $role = $user['role'] ?? null;
        $isPrivileged = in_array($role, ['admin', 'manager'], true);

        $filters = [
            'only_active' => !$isPrivileged,
            'status' => $isPrivileged && !empty($query['status']) ? (string) $query['status'] : null,
            'search' => !empty($query['q']) ? trim((string) $query['q']) : (!empty($query['name']) ? trim((string) $query['name']) : null),
            'location' => !empty($query['location']) ? trim((string) $query['location']) : null,
            'city' => !empty($query['city']) ? trim((string) $query['city']) : null,
            'country' => !empty($query['country']) ? trim((string) $query['country']) : null,
            'category' => !empty($query['category']) ? trim((string) $query['category']) : null,
            'star_rating' => isset($query['star_rating']) && ctype_digit((string) $query['star_rating']) ? (int) $query['star_rating'] : null,
            'min_rating' => isset($query['min_rating']) && ctype_digit((string) $query['min_rating']) ? (int) $query['min_rating'] : null,
            'sort' => !empty($query['sort']) ? (string) $query['sort'] : 'newest',
        ];

        // If a manager requests only their assigned hotels via ?assigned=1
        if ($role === 'manager' && !empty($query['assigned'])) {
            $filters['manager_id'] = (int) $user['id'];
        }

        $result = $this->hotelModel->list($filters, $pagination['per_page'], $pagination['offset']);
        $result['items'] = array_map([$this, 'formatHotel'], $result['items']);
        return $result;
    }

    public function getById(int $id, ?array $user): array
    {
        $hotel = $this->hotelModel->findById($id);
        if ($hotel === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $role = $user['role'] ?? null;
        if ($hotel['status'] !== 'active' && $role !== 'admin') {
            $isAssignedManager = $role === 'manager'
                && $this->userModel->isManagerAssignedToHotel((int) $user['id'], $id);
            if (!$isAssignedManager) {
                throw AppException::notFound('Hotel not found.');
            }
        }

        $formatted = $this->formatHotel($hotel);
        $formatted['amenities'] = $this->amenityModel->findByHotel($id);
        return $formatted;
    }

    public function create(array $input, ?array $imageFile, array $user): array
    {
        $errors = [];
        $name = Validator::requireString($input, 'name', $errors, 2, 150, 'Hotel name');
        $description = Validator::optionalString($input, 'description', $errors, 5000, 'Description');
        $location = Validator::requireString($input, 'location', $errors, 2, 150, 'Location');
        $address = Validator::requireString($input, 'address', $errors, 3, 255, 'Address');
        $city = Validator::requireString($input, 'city', $errors, 2, 100, 'City');
        $country = Validator::requireString($input, 'country', $errors, 2, 100, 'Country');
        $contactNumber = Validator::requireString($input, 'contact_number', $errors, 5, 30, 'Contact number');
        $email = Validator::requireEmail($input, 'email', $errors);
        $category = array_key_exists('category', $input)
            ? Validator::requireString($input, 'category', $errors, 2, 50, 'Category')
            : 'Standard';
        $starRating = array_key_exists('star_rating', $input)
            ? Validator::requireInt($input, 'star_rating', $errors, 1, 5, 'Star rating')
            : 3;
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : 'active';

        Validator::assertNoErrors($errors);

        $imageFilename = null;
        if ($imageFile !== null && ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $imageFilename = $this->uploader->uploadHotelImage($imageFile);
        }

        try {
            $id = $this->hotelModel->create([
                'name' => $name,
                'description' => $description,
                'location' => $location,
                'address' => $address,
                'city' => $city,
                'country' => $country,
                'contact_number' => $contactNumber,
                'email' => $email,
                'category' => $category,
                'star_rating' => $starRating,
                'image_path' => $imageFilename,
                'status' => $status,
                'created_by' => (int) $user['id'],
            ]);
        } catch (\Throwable $e) {
            if ($imageFilename !== null) {
                $this->uploader->deleteHotelImage($imageFilename);
            }
            throw $e;
        }

        return $this->getById($id, $user);
    }

    public function update(int $id, array $input, ?array $imageFile, array $user): array
    {
        $existing = $this->hotelModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $this->assertCanManageHotel($user, $id);

        $errors = [];
        $name = array_key_exists('name', $input)
            ? Validator::requireString($input, 'name', $errors, 2, 150, 'Hotel name')
            : $existing['name'];
        $description = array_key_exists('description', $input)
            ? Validator::optionalString($input, 'description', $errors, 5000, 'Description')
            : $existing['description'];
        $location = array_key_exists('location', $input)
            ? Validator::requireString($input, 'location', $errors, 2, 150, 'Location')
            : $existing['location'];
        $address = array_key_exists('address', $input)
            ? Validator::requireString($input, 'address', $errors, 3, 255, 'Address')
            : $existing['address'];
        $city = array_key_exists('city', $input)
            ? Validator::requireString($input, 'city', $errors, 2, 100, 'City')
            : $existing['city'];
        $country = array_key_exists('country', $input)
            ? Validator::requireString($input, 'country', $errors, 2, 100, 'Country')
            : $existing['country'];
        $contactNumber = array_key_exists('contact_number', $input)
            ? Validator::requireString($input, 'contact_number', $errors, 5, 30, 'Contact number')
            : $existing['contact_number'];
        $email = array_key_exists('email', $input)
            ? Validator::requireEmail($input, 'email', $errors)
            : $existing['email'];
        $category = array_key_exists('category', $input)
            ? Validator::requireString($input, 'category', $errors, 2, 50, 'Category')
            : $existing['category'];
        $starRating = array_key_exists('star_rating', $input)
            ? Validator::requireInt($input, 'star_rating', $errors, 1, 5, 'Star rating')
            : (int) $existing['star_rating'];
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : $existing['status'];

        Validator::assertNoErrors($errors);

        $newImage = $existing['image_path'];
        $uploadedNew = null;
        if ($imageFile !== null && ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadedNew = $this->uploader->uploadHotelImage($imageFile);
            $newImage = $uploadedNew;
        }

        try {
            $this->hotelModel->update($id, [
                'name' => $name,
                'description' => $description,
                'location' => $location,
                'address' => $address,
                'city' => $city,
                'country' => $country,
                'contact_number' => $contactNumber,
                'email' => $email,
                'category' => $category,
                'star_rating' => $starRating,
                'image_path' => $newImage,
                'status' => $status,
            ]);
        } catch (\Throwable $e) {
            if ($uploadedNew !== null) {
                $this->uploader->deleteHotelImage($uploadedNew);
            }
            throw $e;
        }

        if ($uploadedNew !== null && !empty($existing['image_path'])) {
            $this->uploader->deleteHotelImage($existing['image_path']);
        }

        return $this->getById($id, $user);
    }

    public function uploadImage(int $id, ?array $imageFile, array $user): array
    {
        $existing = $this->hotelModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $this->assertCanManageHotel($user, $id);

        if ($imageFile === null) {
            throw AppException::badRequest('Please upload an image file using the "image" field.');
        }

        $filename = $this->uploader->uploadHotelImage($imageFile);
        $this->hotelModel->updateImage($id, $filename);

        if (!empty($existing['image_path'])) {
            $this->uploader->deleteHotelImage($existing['image_path']);
        }

        return $this->getById($id, $user);
    }

    public function deleteOrDeactivate(int $id, string $mode): array
    {
        $existing = $this->hotelModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Hotel not found.');
        }

        if ($mode === 'deactivate') {
            $this->hotelModel->updateStatus($id, 'inactive');
            $updated = $this->hotelModel->findById($id);
            return [
                'action' => 'deactivated',
                'hotel' => $this->formatHotel($updated),
            ];
        }

        if ($this->hotelModel->hasBookings($id)) {
            throw AppException::conflict(
                'Cannot delete hotel because it has existing booking records. Use ?mode=deactivate to deactivate it instead.'
            );
        }

        if ($this->hotelModel->hasRooms($id)) {
            throw AppException::conflict(
                'Cannot delete hotel while rooms are attached to it. Remove rooms first or use ?mode=deactivate.'
            );
        }

        $this->hotelModel->delete($id);
        if (!empty($existing['image_path'])) {
            $this->uploader->deleteHotelImage($existing['image_path']);
        }

        return [
            'action' => 'deleted',
            'id' => $id,
        ];
    }

    public function getManagers(int $hotelId): array
    {
        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }
        return $this->hotelModel->getManagers($hotelId);
    }

    public function syncManagers(int $hotelId, array $input): array
    {
        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $errors = [];
        $managerIds = Validator::requireIntArray($input, 'manager_ids', $errors, true);
        Validator::assertNoErrors($errors);

        if ($managerIds !== []) {
            $validIds = $this->userModel->findExistingIds($managerIds, 'manager');
            $invalid = array_diff($managerIds, $validIds);
            if ($invalid !== []) {
                throw AppException::validation('All assigned users must exist and have the manager role.', [
                    'manager_ids' => 'Invalid manager ID(s): ' . implode(', ', $invalid),
                ]);
            }
        }

        $this->hotelModel->syncManagers($hotelId, $managerIds);
        return $this->hotelModel->getManagers($hotelId);
    }

    public function assertCanManageHotel(array $user, int $hotelId): void
    {
        if ($user['role'] === 'admin') {
            return;
        }
        if ($user['role'] === 'manager' && $this->userModel->isManagerAssignedToHotel((int) $user['id'], $hotelId)) {
            return;
        }
        throw AppException::forbidden('You do not have permission to manage this hotel.');
    }

    private function formatHotel(array $hotel): array
    {
        $hotel['id'] = (int) $hotel['id'];
        $hotel['star_rating'] = (int) $hotel['star_rating'];
        $hotel['total_rooms'] = isset($hotel['total_rooms']) ? (int) $hotel['total_rooms'] : 0;
        $hotel['min_price'] = $hotel['min_price'] !== null ? round((float) $hotel['min_price'], 2) : null;
        $hotel['max_price'] = $hotel['max_price'] !== null ? round((float) $hotel['max_price'], 2) : null;
        $hotel['image_url'] = !empty($hotel['image_path'])
            ? '/api/uploads/hotels/' . basename($hotel['image_path'])
            : null;
        return $hotel;
    }
}
