<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Helpers\Validator;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Room;
use DateTimeImmutable;

/**
 * Date-based room availability checking and server-side stay price calculation.
 */
class AvailabilityService
{
    private Room $roomModel;
    private Hotel $hotelModel;
    private Booking $bookingModel;

    public function __construct(Room $roomModel, Hotel $hotelModel, Booking $bookingModel)
    {
        $this->roomModel = $roomModel;
        $this->hotelModel = $hotelModel;
        $this->bookingModel = $bookingModel;
    }

    /**
     * Checks availability for either a specific room_id or all rooms in a hotel_id.
     */
    public function check(array $query): array
    {
        [$checkIn, $checkOut, $nights] = $this->validateDateRange($query);

        $guests = null;
        if (isset($query['guests']) && $query['guests'] !== '') {
            if (filter_var($query['guests'], FILTER_VALIDATE_INT) === false || (int) $query['guests'] < 1) {
                throw AppException::validation('Validation failed.', [
                    'guests' => 'Guests must be a positive integer.',
                ]);
            }
            $guests = (int) $query['guests'];
        }

        if (isset($query['room_id']) && $query['room_id'] !== '') {
            if (filter_var($query['room_id'], FILTER_VALIDATE_INT) === false || (int) $query['room_id'] < 1) {
                throw AppException::validation('Validation failed.', [
                    'room_id' => 'Room ID must be a positive integer.',
                ]);
            }
            return $this->checkRoom((int) $query['room_id'], $checkIn, $checkOut, $nights, $guests);
        }

        if (isset($query['hotel_id']) && $query['hotel_id'] !== '') {
            if (filter_var($query['hotel_id'], FILTER_VALIDATE_INT) === false || (int) $query['hotel_id'] < 1) {
                throw AppException::validation('Validation failed.', [
                    'hotel_id' => 'Hotel ID must be a positive integer.',
                ]);
            }
            return $this->getAvailableRoomsForHotel((int) $query['hotel_id'], $query);
        }

        throw AppException::validation('Provide either room_id or hotel_id along with check_in and check_out dates.');
    }

    public function getAvailableRoomsForHotel(int $hotelId, array $query): array
    {
        $hotel = $this->hotelModel->findById($hotelId);
        if ($hotel === null || $hotel['status'] !== 'active') {
            throw AppException::notFound('Hotel not found.');
        }

        [$checkIn, $checkOut, $nights] = $this->validateDateRange($query);

        $filters = [
            'guests' => isset($query['guests']) && ctype_digit((string) $query['guests']) ? (int) $query['guests'] : null,
            'room_type' => !empty($query['room_type']) ? trim((string) $query['room_type']) : null,
            'min_price' => isset($query['min_price']) && is_numeric($query['min_price']) ? (float) $query['min_price'] : null,
            'max_price' => isset($query['max_price']) && is_numeric($query['max_price']) ? (float) $query['max_price'] : null,
        ];

        $rooms = $this->roomModel->findAvailableByHotel($hotelId, $checkIn, $checkOut, $filters);

        $formatted = array_map(static function (array $room) use ($nights): array {
            $pricePerNight = round((float) $room['price_per_night'], 2);
            $room['id'] = (int) $room['id'];
            $room['hotel_id'] = (int) $room['hotel_id'];
            $room['max_occupancy'] = (int) $room['max_occupancy'];
            $room['price_per_night'] = $pricePerNight;
            $room['nights'] = $nights;
            $room['total_price'] = round($pricePerNight * $nights, 2);
            return $room;
        }, $rooms);

        return [
            'hotel_id' => $hotelId,
            'hotel_name' => $hotel['name'],
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'nights' => $nights,
            'available_count' => count($formatted),
            'rooms' => $formatted,
        ];
    }

    private function checkRoom(
        int $roomId,
        string $checkIn,
        string $checkOut,
        int $nights,
        ?int $guests
    ): array {
        $room = $this->roomModel->findById($roomId);
        if ($room === null) {
            throw AppException::notFound('Room not found.');
        }

        $pricePerNight = round((float) $room['price_per_night'], 2);
        $totalPrice = round($pricePerNight * $nights, 2);

        $available = true;
        $reason = null;

        if ($room['hotel_status'] !== 'active') {
            $available = false;
            $reason = 'The hotel is currently inactive.';
        } elseif ($room['status'] !== 'available') {
            $available = false;
            $reason = 'The room is currently unavailable (' . $room['status'] . ').';
        } elseif ($guests !== null && $guests > (int) $room['max_occupancy']) {
            $available = false;
            $reason = 'Guest count exceeds maximum room occupancy (' . $room['max_occupancy'] . ').';
        } elseif ($this->bookingModel->hasOverlappingBooking($roomId, $checkIn, $checkOut)) {
            $available = false;
            $reason = 'Room already has an active reservation for the selected dates.';
        }

        return [
            'room_id' => (int) $room['id'],
            'hotel_id' => (int) $room['hotel_id'],
            'hotel_name' => $room['hotel_name'],
            'room_number' => $room['room_number'],
            'room_type' => $room['room_type'],
            'max_occupancy' => (int) $room['max_occupancy'],
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'nights' => $nights,
            'price_per_night' => $pricePerNight,
            'total_price' => $totalPrice,
            'available' => $available,
            'reason' => $reason,
        ];
    }

    /**
     * Validates check_in/check_out dates (accepting both check_in and check_in_date aliases)
     * and returns [checkInStr, checkOutStr, nights].
     */
    public function validateDateRange(array $input): array
    {
        $normalized = [
            'check_in' => $input['check_in'] ?? $input['check_in_date'] ?? null,
            'check_out' => $input['check_out'] ?? $input['check_out_date'] ?? null,
        ];

        $errors = [];
        $checkIn = Validator::requireDate($normalized, 'check_in', $errors, 'Check-in date');
        $checkOut = Validator::requireDate($normalized, 'check_out', $errors, 'Check-out date');

        $today = new DateTimeImmutable('today');
        if ($checkIn !== null && $checkIn < $today) {
            $errors['check_in'] = 'Check-in date cannot be in the past.';
        }

        if ($checkIn !== null && $checkOut !== null && $checkOut <= $checkIn) {
            $errors['check_out'] = 'Check-out date must be after check-in date.';
        }

        Validator::assertNoErrors($errors);

        $nights = (int) $checkIn->diff($checkOut)->days;
        return [
            $checkIn->format('Y-m-d'),
            $checkOut->format('Y-m-d'),
            $nights,
        ];
    }
}
