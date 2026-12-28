<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Validator;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\User;

/**
 * Business logic for room management with hotel ownership checks for managers.
 */
class RoomService
{
    private const ALLOWED_STATUSES = ['available', 'maintenance', 'inactive'];

    private Room $roomModel;
    private Hotel $hotelModel;
    private User $userModel;

    public function __construct(Room $roomModel, Hotel $hotelModel, User $userModel)
    {
        $this->roomModel = $roomModel;
        $this->hotelModel = $hotelModel;
        $this->userModel = $userModel;
    }

    public function list(array $query, array $pagination, ?array $user, ?int $forcedHotelId = null): array
    {
        $role = $user['role'] ?? null;
        $isPrivileged = in_array($role, ['admin', 'manager'], true);

        $hotelId = $forcedHotelId;
        if ($hotelId === null && isset($query['hotel_id']) && ctype_digit((string) $query['hotel_id'])) {
            $hotelId = (int) $query['hotel_id'];
        }

        if ($forcedHotelId !== null) {
            $hotel = $this->hotelModel->findById($forcedHotelId);
            if ($hotel === null) {
                throw AppException::notFound('Hotel not found.');
            }
            if ($hotel['status'] !== 'active' && !$isPrivileged) {
                throw AppException::notFound('Hotel not found.');
            }
        }

        $filters = [
            'only_public' => !$isPrivileged,
            'hotel_id' => $hotelId,
            'room_type' => !empty($query['room_type']) ? trim((string) $query['room_type']) : null,
            'status' => $isPrivileged && !empty($query['status']) ? (string) $query['status'] : null,
            'min_price' => isset($query['min_price']) && is_numeric($query['min_price']) ? (float) $query['min_price'] : null,
            'max_price' => isset($query['max_price']) && is_numeric($query['max_price']) ? (float) $query['max_price'] : null,
            'min_occupancy' => isset($query['min_occupancy']) && ctype_digit((string) $query['min_occupancy'])
                ? (int) $query['min_occupancy']
                : (isset($query['guests']) && ctype_digit((string) $query['guests']) ? (int) $query['guests'] : null),
            'search' => !empty($query['q']) ? trim((string) $query['q']) : null,
            'sort' => !empty($query['sort']) ? (string) $query['sort'] : 'newest',
        ];

        $result = $this->roomModel->list($filters, $pagination['per_page'], $pagination['offset']);
        $result['items'] = array_map([$this, 'formatRoom'], $result['items']);
        return $result;
    }

    public function getById(int $id, ?array $user): array
    {
        $room = $this->roomModel->findById($id);
        if ($room === null) {
            throw AppException::notFound('Room not found.');
        }

        $role = $user['role'] ?? null;
        $isPrivileged = in_array($role, ['admin', 'manager'], true);
        if (!$isPrivileged && ($room['hotel_status'] !== 'active' || $room['status'] === 'inactive')) {
            throw AppException::notFound('Room not found.');
        }

        return $this->formatRoom($room);
    }

    public function create(array $input, array $user): array
    {
        $errors = [];
        $hotelId = Validator::requireInt($input, 'hotel_id', $errors, 1, null, 'Hotel ID');
        $roomNumber = Validator::requireString($input, 'room_number', $errors, 1, 30, 'Room number');
        $roomType = Validator::requireString($input, 'room_type', $errors, 2, 50, 'Room type');
        $description = Validator::optionalString($input, 'description', $errors, 3000, 'Description');
        $maxOccupancy = Validator::requireInt($input, 'max_occupancy', $errors, 1, 50, 'Maximum occupancy');
        $bedConfiguration = Validator::requireString($input, 'bed_configuration', $errors, 2, 100, 'Bed configuration');
        $pricePerNight = Validator::requireDecimal($input, 'price_per_night', $errors, 0.01, 999999.99, 'Price per night');
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : 'available';

        Validator::assertNoErrors($errors);

        if ($this->hotelModel->findById($hotelId) === null) {
            throw AppException::notFound('Hotel not found.');
        }

        $this->assertCanManageHotel($user, $hotelId);

        if ($this->roomModel->roomNumberExists($hotelId, $roomNumber)) {
            throw AppException::conflict("Room number '{$roomNumber}' already exists in this hotel.");
        }

        $id = $this->roomModel->create([
            'hotel_id' => $hotelId,
            'room_number' => $roomNumber,
            'room_type' => $roomType,
            'description' => $description,
            'max_occupancy' => $maxOccupancy,
            'bed_configuration' => $bedConfiguration,
            'price_per_night' => $pricePerNight,
            'status' => $status,
        ]);

        return $this->getById($id, $user);
    }

    public function update(int $id, array $input, array $user): array
    {
        $existing = $this->roomModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Room not found.');
        }

        $this->assertCanManageHotel($user, (int) $existing['hotel_id']);

        $errors = [];
        $hotelId = array_key_exists('hotel_id', $input)
            ? Validator::requireInt($input, 'hotel_id', $errors, 1, null, 'Hotel ID')
            : (int) $existing['hotel_id'];
        $roomNumber = array_key_exists('room_number', $input)
            ? Validator::requireString($input, 'room_number', $errors, 1, 30, 'Room number')
            : $existing['room_number'];
        $roomType = array_key_exists('room_type', $input)
            ? Validator::requireString($input, 'room_type', $errors, 2, 50, 'Room type')
            : $existing['room_type'];
        $description = array_key_exists('description', $input)
            ? Validator::optionalString($input, 'description', $errors, 3000, 'Description')
            : $existing['description'];
        $maxOccupancy = array_key_exists('max_occupancy', $input)
            ? Validator::requireInt($input, 'max_occupancy', $errors, 1, 50, 'Maximum occupancy')
            : (int) $existing['max_occupancy'];
        $bedConfiguration = array_key_exists('bed_configuration', $input)
            ? Validator::requireString($input, 'bed_configuration', $errors, 2, 100, 'Bed configuration')
            : $existing['bed_configuration'];
        $pricePerNight = array_key_exists('price_per_night', $input)
            ? Validator::requireDecimal($input, 'price_per_night', $errors, 0.01, 999999.99, 'Price per night')
            : (float) $existing['price_per_night'];
        $status = array_key_exists('status', $input)
            ? Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status')
            : $existing['status'];

        Validator::assertNoErrors($errors);

        if ($hotelId !== (int) $existing['hotel_id']) {
            if ($this->roomModel->hasBookings($id)) {
                throw AppException::conflict('Cannot move a room to another hotel while it has booking records.');
            }
            if ($this->hotelModel->findById($hotelId) === null) {
                throw AppException::notFound('Target hotel not found.');
            }
            $this->assertCanManageHotel($user, $hotelId);
        }

        if ($this->roomModel->roomNumberExists($hotelId, $roomNumber, $id)) {
            throw AppException::conflict("Room number '{$roomNumber}' already exists in this hotel.");
        }

        $this->roomModel->update($id, [
            'hotel_id' => $hotelId,
            'room_number' => $roomNumber,
            'room_type' => $roomType,
            'description' => $description,
            'max_occupancy' => $maxOccupancy,
            'bed_configuration' => $bedConfiguration,
            'price_per_night' => $pricePerNight,
            'status' => $status,
        ]);

        return $this->getById($id, $user);
    }

    public function deleteOrDeactivate(int $id, string $mode, array $user): array
    {
        $existing = $this->roomModel->findById($id);
        if ($existing === null) {
            throw AppException::notFound('Room not found.');
        }

        $this->assertCanManageHotel($user, (int) $existing['hotel_id']);

        if ($mode === 'deactivate') {
            $this->roomModel->updateStatus($id, 'inactive');
            return [
                'action' => 'deactivated',
                'room' => $this->getById($id, $user),
            ];
        }

        if ($this->roomModel->hasBookings($id)) {
            throw AppException::conflict(
                'Cannot delete room because it has existing booking records. Use ?mode=deactivate to deactivate it instead.'
            );
        }

        $this->roomModel->delete($id);
        return [
            'action' => 'deleted',
            'id' => $id,
        ];
    }

    private function assertCanManageHotel(array $user, int $hotelId): void
    {
        if ($user['role'] === 'admin') {
            return;
        }
        if ($user['role'] === 'manager' && $this->userModel->isManagerAssignedToHotel((int) $user['id'], $hotelId)) {
            return;
        }
        throw AppException::forbidden('You do not have permission to manage rooms for this hotel.');
    }

    private function formatRoom(array $room): array
    {
        $room['id'] = (int) $room['id'];
        $room['hotel_id'] = (int) $room['hotel_id'];
        $room['max_occupancy'] = (int) $room['max_occupancy'];
        $room['price_per_night'] = round((float) $room['price_per_night'], 2);
        return $room;
    }
}
