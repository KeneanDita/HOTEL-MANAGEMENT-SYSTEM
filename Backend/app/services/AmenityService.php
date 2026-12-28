<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Validator;
use App\Models\Amenity;
use App\Models\Hotel;
use App\Models\User;

/**
 * Business logic for amenities CRUD and hotel-amenity M:N associations.
 */
class AmenityService
{
    private Amenity $amenityModel;
    private Hotel $hotelModel;
    private User $userModel;

    public function __construct(Amenity $amenityModel, Hotel $hotelModel, User $userModel)
    {
        $this->amenityModel = $amenityModel;
        $this->hotelModel = $hotelModel;
        $this->userModel = $userModel;
    }

    public function list(array $query): array
    {
        $search = !empty($query['q']) ? trim((string) $query['q']) : (!empty($query['search']) ? trim((string) $query['search']) : null);
        $items = $this->amenityModel->findAll($search);
        return array_map(static function (array $item): array {
            $item['id'] = (int) $item['id'];
            $item['hotels_count'] = (int) ($item['hotels_count'] ?? 0);
            return $item;
        }, $items);
    }

    public function getById(int $id): array
    {
        $amenity = $this->amenityModel->findById($id);
        if ($amenity === null) {
            throw AppException::notFound('Amenity not found.');
        }
        $amenity['id'] = (int) $amenity['id'];
        $amenity['hotels_count'] = (int) ($amenity['hotels_count'] ?? 0);
        return $amenity;
    }

    public function create(array $input): array
    {
        $errors = [];
        $name = Validator::requireString($input, 'name', $errors, 2, 100, 'Amenity name');
        $description = Validator::optionalString($input, 'description', $errors, 255, 'Description');
        $icon = Validator::optionalString($input, 'icon', $errors, 100, 'Icon');
        Validator::assertNoErrors($errors);

        if ($this->amenityModel->nameExists($name)) {
            throw AppException::conflict("Amenity '{$name}' already exists.");
        }

        $id = $this->amenityModel->create([
            'name' => $name,
            'description' => $description,
            'icon' => $icon,
        ]);

        return $this->getById($id);
    }

    public function update(int $id, array $input): array
    {
        $existing = $this->amenityModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Amenity not found.');
        }

        $errors = [];
        $name = array_key_exists('name', $input)
            ? Validator::requireString($input, 'name', $errors, 2, 100, 'Amenity name')
            : $existing['name'];
        $description = array_key_exists('description', $input)
            ? Validator::optionalString($input, 'description', $errors, 255, 'Description')
            : $existing['description'];
        $icon = array_key_exists('icon', $input)
            ? Validator::optionalString($input, 'icon', $errors, 100, 'Icon')
            : $existing['icon'];
        Validator::assertNoErrors($errors);

        if (strtolower($name) !== strtolower($existing['name']) && $this->amenityModel->nameExists($name, $id)) {
            throw AppException::conflict("Amenity '{$name}' already exists.");
        }

        $this->amenityModel->update($id, [
            'name' => $name,
            'description' => $description,
            'icon' => $icon,
        ]);

        return $this->getById($id);
    }

    public function delete(int $id): array
    {
        $existing = $this->amenityModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Amenity not found.');
        }

        $this->amenityModel->delete($id);
        return ['id' => $id];
    }

    public function getHotelAmenities(int $hotelId, ?array $user): array
    {
        $hotel = $this->hotelModel->findById($hotelId);
        if ($hotel === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $role = $user['role'] ?? null;
        if ($hotel['status'] !== 'active' && !in_array($role, ['admin', 'manager'], true)) {
            throw AppException::notFound('Hotel not found.');
        }

        $items = $this->amenityModel->findByHotel($hotelId);
        return array_map(static function (array $item): array {
            $item['id'] = (int) $item['id'];
            return $item;
        }, $items);
    }

    public function attachToHotel(int $hotelId, array $input, array $user): array
    {
        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }
        $this->assertCanManageHotel($user, $hotelId);

        $errors = [];
        $amenityId = Validator::requireInt($input, 'amenity_id', $errors, 1, null, 'Amenity ID');
        Validator::assertNoErrors($errors);

        if ($this->amenityModel->findById($amenityId) === null) {
            throw AppException::notFound('Amenity not found.');
        }

        $this->amenityModel->attachToHotel($hotelId, $amenityId);
        return $this->amenityModel->findByHotel($hotelId);
    }

    public function detachFromHotel(int $hotelId, int $amenityId, array $user): array
    {
        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }
        $this->assertCanManageHotel($user, $hotelId);

        $detached = $this->amenityModel->detachFromHotel($hotelId, $amenityId);
        if (!$detached) {
            throw AppException::notFound('Amenity is not associated with this hotel.');
        }

        return $this->amenityModel->findByHotel($hotelId);
    }

    public function syncForHotel(int $hotelId, array $input, array $user): array
    {
        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }
        $this->assertCanManageHotel($user, $hotelId);

        $errors = [];
        $amenityIds = Validator::requireIntArray($input, 'amenity_ids', $errors, true);
        Validator::assertNoErrors($errors);

        if ($amenityIds !== []) {
            $existingIds = $this->amenityModel->findExistingIds($amenityIds);
            $missing = array_diff($amenityIds, $existingIds);
            if ($missing !== []) {
                throw AppException::validation('One or more amenity IDs do not exist.', [
                    'amenity_ids' => 'Unknown amenity ID(s): ' . implode(', ', $missing),
                ]);
            }
        }

        $this->amenityModel->syncForHotel($hotelId, $amenityIds);
        return $this->amenityModel->findByHotel($hotelId);
    }

    private function assertCanManageHotel(array $user, int $hotelId): void
    {
        if ($user['role'] === 'admin') {
            return;
        }
        if ($user['role'] === 'manager' && $this->userModel->isManagerAssignedToHotel((int) $user['id'], $hotelId)) {
            return;
        }
        throw AppException::forbidden('You do not have permission to manage amenities for this hotel.');
    }
}
