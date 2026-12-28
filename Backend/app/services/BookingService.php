<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Validator;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use DateTimeImmutable;
use PDO;

/**
 * Transactional booking management with row-level locking (SELECT ... FOR UPDATE),
 * strict ownership/RBAC checks, state-transition rules, and server-side pricing.
 */
class BookingService
{
    private const ALLOWED_STATUSES = ['pending', 'confirmed', 'cancelled', 'completed'];

    private const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['completed', 'cancelled'],
        'cancelled' => [],
        'completed' => [],
    ];

    private PDO $pdo;
    private Booking $bookingModel;
    private Room $roomModel;
    private User $userModel;
    private AvailabilityService $availabilityService;

    public function __construct(
        PDO $pdo,
        Booking $bookingModel,
        Room $roomModel,
        User $userModel,
        AvailabilityService $availabilityService
    ) {
        $this->pdo = $pdo;
        $this->bookingModel = $bookingModel;
        $this->roomModel = $roomModel;
        $this->userModel = $userModel;
        $this->availabilityService = $availabilityService;
    }

    public function list(array $query, array $pagination, array $user): array
    {
        $filters = [
            'status' => !empty($query['status']) ? (string) $query['status'] : null,
            'hotel_id' => isset($query['hotel_id']) && ctype_digit((string) $query['hotel_id']) ? (int) $query['hotel_id'] : null,
            'room_id' => isset($query['room_id']) && ctype_digit((string) $query['room_id']) ? (int) $query['room_id'] : null,
            'from_date' => !empty($query['from_date']) ? (string) $query['from_date'] : null,
            'to_date' => !empty($query['to_date']) ? (string) $query['to_date'] : null,
        ];

        if ($user['role'] === 'customer') {
            $filters['customer_id'] = (int) $user['id'];
        } elseif ($user['role'] === 'manager') {
            $filters['manager_id'] = (int) $user['id'];
        } elseif ($user['role'] === 'admin' && isset($query['customer_id']) && ctype_digit((string) $query['customer_id'])) {
            $filters['customer_id'] = (int) $query['customer_id'];
        }

        $result = $this->bookingModel->list($filters, $pagination['per_page'], $pagination['offset']);
        $result['items'] = array_map([$this, 'formatBooking'], $result['items']);
        return $result;
    }

    public function getById(int $id, array $user): array
    {
        $booking = $this->bookingModel->findById($id);
        if ($booking === null) {
            throw AppException::notFound('Booking not found.');
        }

        $this->assertCanAccessBooking($user, $booking);
        return $this->formatBooking($booking);
    }

    public function create(array $input, array $user): array
    {
        $errors = [];
        $roomId = Validator::requireInt($input, 'room_id', $errors, 1, null, 'Room ID');
        $guestsCount = Validator::requireInt($input, 'guests_count', $errors, 1, 50, 'Number of guests');
        $specialRequests = Validator::optionalString($input, 'special_requests', $errors, 2000, 'Special requests');
        $requestedHotelId = null;
        if (array_key_exists('hotel_id', $input) && $input['hotel_id'] !== null && $input['hotel_id'] !== '') {
            $requestedHotelId = Validator::requireInt($input, 'hotel_id', $errors, 1, null, 'Hotel ID');
        }
        Validator::assertNoErrors($errors);

        [$checkIn, $checkOut, $nights] = $this->availabilityService->validateDateRange($input);

        // Customers always book for themselves; admins may specify a customer_id
        $customerId = (int) $user['id'];
        if ($user['role'] === 'admin' && isset($input['customer_id'])) {
            $cidErrors = [];
            $customerId = Validator::requireInt($input, 'customer_id', $cidErrors, 1, null, 'Customer ID');
            Validator::assertNoErrors($cidErrors);
            if ($this->userModel->findPublicById($customerId) === null) {
                throw AppException::notFound('Customer not found.');
            }
        } elseif ($user['role'] === 'manager') {
            throw AppException::forbidden('Managers cannot create customer reservations.');
        }

        $this->pdo->beginTransaction();
        try {
            // Lock the room row first to serialize concurrent booking attempts for this room
            $room = $this->roomModel->findByIdForUpdate($roomId);
            if ($room === null) {
                throw AppException::notFound('Room not found.');
            }

            $hotelId = (int) $room['hotel_id'];
            if ($requestedHotelId !== null && $requestedHotelId !== $hotelId) {
                throw AppException::badRequest('Selected room does not belong to the specified hotel.');
            }

            if ($room['hotel_status'] !== 'active') {
                throw AppException::conflict('Cannot book a room in an inactive hotel.');
            }

            if ($room['status'] !== 'available') {
                throw AppException::conflict('This room is currently unavailable for booking (' . $room['status'] . ').');
            }

            if ($guestsCount > (int) $room['max_occupancy']) {
                throw AppException::validation('Guest count exceeds room capacity.', [
                    'guests_count' => 'This room accommodates at most ' . $room['max_occupancy'] . ' guest(s).',
                ]);
            }

            // Re-verify overlapping bookings inside the transaction with row lock
            if ($this->bookingModel->hasOverlappingBooking($roomId, $checkIn, $checkOut, null, true)) {
                throw AppException::conflict('This room is already booked for the selected dates.');
            }

            // Server-side price calculation (never trust client-supplied prices)
            $pricePerNight = round((float) $room['price_per_night'], 2);
            $totalPrice = round($pricePerNight * $nights, 2);

            $bookingId = $this->bookingModel->create([
                'customer_id' => $customerId,
                'hotel_id' => $hotelId,
                'room_id' => $roomId,
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'guests_count' => $guestsCount,
                'nights' => $nights,
                'price_per_night' => $pricePerNight,
                'total_price' => $totalPrice,
                'status' => 'pending',
                'special_requests' => $specialRequests,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($bookingId, $user);
    }

    public function update(int $id, array $input, array $user): array
    {
        $this->pdo->beginTransaction();
        try {
            $existing = $this->bookingModel->findByIdForUpdate($id);
            if ($existing === null) {
                throw AppException::notFound('Booking not found.');
            }

            $this->assertCanAccessBooking($user, $existing);

            if (!in_array($existing['status'], ['pending', 'confirmed'], true)) {
                throw AppException::conflict('Only pending or confirmed bookings can be updated.');
            }

            $today = new DateTimeImmutable('today');
            $existingCheckIn = new DateTimeImmutable($existing['check_in_date']);
            if ($existingCheckIn < $today && $user['role'] === 'customer') {
                throw AppException::conflict('Cannot modify a booking whose check-in date has already passed.');
            }

            $errors = [];
            $roomId = array_key_exists('room_id', $input)
                ? Validator::requireInt($input, 'room_id', $errors, 1, null, 'Room ID')
                : (int) $existing['room_id'];
            $guestsCount = array_key_exists('guests_count', $input)
                ? Validator::requireInt($input, 'guests_count', $errors, 1, 50, 'Number of guests')
                : (int) $existing['guests_count'];
            $specialRequests = array_key_exists('special_requests', $input)
                ? Validator::optionalString($input, 'special_requests', $errors, 2000, 'Special requests')
                : $existing['special_requests'];
            Validator::assertNoErrors($errors);

            $dateInput = [
                'check_in' => $input['check_in'] ?? $input['check_in_date'] ?? $existing['check_in_date'],
                'check_out' => $input['check_out'] ?? $input['check_out_date'] ?? $existing['check_out_date'],
            ];
            [$checkIn, $checkOut, $nights] = $this->availabilityService->validateDateRange($dateInput);

            $room = $this->roomModel->findByIdForUpdate($roomId);
            if ($room === null) {
                throw AppException::notFound('Room not found.');
            }

            // Managers may only move bookings within their assigned hotels
            if ($user['role'] === 'manager' && !$this->userModel->isManagerAssignedToHotel((int) $user['id'], (int) $room['hotel_id'])) {
                throw AppException::forbidden('You can only update bookings for your assigned hotels.');
            }

            if ($room['hotel_status'] !== 'active' || $room['status'] !== 'available') {
                throw AppException::conflict('Selected room is not available for booking.');
            }

            if ($guestsCount > (int) $room['max_occupancy']) {
                throw AppException::validation('Guest count exceeds room capacity.', [
                    'guests_count' => 'This room accommodates at most ' . $room['max_occupancy'] . ' guest(s).',
                ]);
            }

            if ($this->bookingModel->hasOverlappingBooking($roomId, $checkIn, $checkOut, $id, true)) {
                throw AppException::conflict('Selected room is already booked for those dates.');
            }

            $pricePerNight = round((float) $room['price_per_night'], 2);
            $totalPrice = round($pricePerNight * $nights, 2);

            $this->bookingModel->update($id, [
                'hotel_id' => (int) $room['hotel_id'],
                'room_id' => $roomId,
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'guests_count' => $guestsCount,
                'nights' => $nights,
                'price_per_night' => $pricePerNight,
                'total_price' => $totalPrice,
                'special_requests' => $specialRequests,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($id, $user);
    }

    public function updateStatus(int $id, array $input, array $user): array
    {
        $errors = [];
        $newStatus = Validator::requireEnum($input, 'status', self::ALLOWED_STATUSES, $errors, 'Status');
        Validator::assertNoErrors($errors);

        $this->pdo->beginTransaction();
        try {
            $booking = $this->bookingModel->findByIdForUpdate($id);
            if ($booking === null) {
                throw AppException::notFound('Booking not found.');
            }

            $this->assertCanAccessBooking($user, $booking);

            if ($user['role'] === 'customer') {
                if ($newStatus !== 'cancelled') {
                    throw AppException::forbidden('Customers may only cancel their own eligible bookings.');
                }
                $this->assertCustomerCanCancel($booking);
            }

            $currentStatus = $booking['status'];
            if ($currentStatus === $newStatus) {
                $this->pdo->commit();
                return $this->getById($id, $user);
            }

            $allowedNext = self::STATUS_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($newStatus, $allowedNext, true)) {
                throw AppException::conflict(
                    "Invalid status transition from '{$currentStatus}' to '{$newStatus}'."
                );
            }

            // Extra safety check when confirming: lock room and ensure no conflict
            if ($newStatus === 'confirmed') {
                $this->roomModel->findByIdForUpdate((int) $booking['room_id']);
                if ($this->bookingModel->hasOverlappingBooking(
                    (int) $booking['room_id'],
                    $booking['check_in_date'],
                    $booking['check_out_date'],
                    $id,
                    true
                )) {
                    throw AppException::conflict('Cannot confirm booking due to an overlapping active reservation.');
                }
            }

            $this->bookingModel->updateStatus($id, $newStatus);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($id, $user);
    }

    public function cancel(int $id, array $user): array
    {
        return $this->updateStatus($id, ['status' => 'cancelled'], $user);
    }

    private function assertCustomerCanCancel(array $booking): void
    {
        if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
            throw AppException::conflict('Only pending or confirmed bookings can be cancelled.');
        }

        $today = new DateTimeImmutable('today');
        $checkIn = new DateTimeImmutable($booking['check_in_date']);
        if ($checkIn <= $today) {
            throw AppException::conflict('Bookings cannot be cancelled on or after the check-in date.');
        }
    }

    private function assertCanAccessBooking(array $user, array $booking): void
    {
        if ($user['role'] === 'admin') {
            return;
        }

        if ($user['role'] === 'customer' && (int) $booking['customer_id'] === (int) $user['id']) {
            return;
        }

        if (
            $user['role'] === 'manager' &&
            $this->userModel->isManagerAssignedToHotel((int) $user['id'], (int) $booking['hotel_id'])
        ) {
            return;
        }

        throw AppException::forbidden('You do not have permission to access this booking.');
    }

    private function formatBooking(array $booking): array
    {
        $booking['id'] = (int) $booking['id'];
        $booking['customer_id'] = (int) $booking['customer_id'];
        $booking['hotel_id'] = (int) $booking['hotel_id'];
        $booking['room_id'] = (int) $booking['room_id'];
        $booking['guests_count'] = (int) $booking['guests_count'];
        $booking['nights'] = (int) $booking['nights'];
        $booking['price_per_night'] = round((float) $booking['price_per_night'], 2);
        $booking['total_price'] = round((float) $booking['total_price'], 2);
        if (isset($booking['max_occupancy'])) {
            $booking['max_occupancy'] = (int) $booking['max_occupancy'];
        }
        return $booking;
    }
}
