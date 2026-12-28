<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access for bookings, including transactional overlap checks with row locking.
 */
class Booking extends BaseModel
{
    private const BASE_SELECT = '
        SELECT b.id, b.customer_id, b.hotel_id, b.room_id,
               b.check_in_date, b.check_out_date, b.guests_count, b.nights,
               b.price_per_night, b.total_price, b.status, b.special_requests,
               b.booking_date, b.updated_at,
               u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
               h.name AS hotel_name, h.location AS hotel_location, h.city AS hotel_city, h.country AS hotel_country,
               r.room_number, r.room_type, r.max_occupancy, r.bed_configuration
        FROM bookings b
        INNER JOIN users u ON u.id = b.customer_id
        INNER JOIN hotels h ON h.id = b.hotel_id
        INNER JOIN rooms r ON r.id = b.room_id';

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::BASE_SELECT . ' WHERE b.id = :id LIMIT 1');
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM bookings WHERE id = :id LIMIT 1 FOR UPDATE');
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Checks whether a room has any overlapping pending or confirmed booking
     * for the half-open interval [checkIn, checkOut).
     */
    public function hasOverlappingBooking(
        int $roomId,
        string $checkIn,
        string $checkOut,
        ?int $excludeBookingId = null,
        bool $forUpdate = false
    ): bool {
        $sql = "SELECT id FROM bookings
                WHERE room_id = :room_id
                  AND status IN ('pending', 'confirmed')
                  AND check_in_date < :check_out
                  AND check_out_date > :check_in";

        $params = [
            'room_id' => $roomId,
            'check_out' => $checkOut,
            'check_in' => $checkIn,
        ];

        if ($excludeBookingId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeBookingId;
        }

        $sql .= ' LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $this->bindValues($stmt, $params);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        [$whereSql, $params] = $this->buildFilters($filters);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM bookings b {$whereSql}");
        $this->bindValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sql = self::BASE_SELECT . " {$whereSql} ORDER BY b.booking_date DESC, b.id DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        $this->bindValues($stmt, $params);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
        ];
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO bookings (
                customer_id, hotel_id, room_id, check_in_date, check_out_date,
                guests_count, nights, price_per_night, total_price, status, special_requests
             ) VALUES (
                :customer_id, :hotel_id, :room_id, :check_in_date, :check_out_date,
                :guests_count, :nights, :price_per_night, :total_price, :status, :special_requests
             )'
        );
        $this->bindValues($stmt, [
            'customer_id' => (int) $data['customer_id'],
            'hotel_id' => (int) $data['hotel_id'],
            'room_id' => (int) $data['room_id'],
            'check_in_date' => $data['check_in_date'],
            'check_out_date' => $data['check_out_date'],
            'guests_count' => (int) $data['guests_count'],
            'nights' => (int) $data['nights'],
            'price_per_night' => number_format((float) $data['price_per_night'], 2, '.', ''),
            'total_price' => number_format((float) $data['total_price'], 2, '.', ''),
            'status' => $data['status'] ?? 'pending',
            'special_requests' => $data['special_requests'] ?? null,
        ]);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE bookings
             SET hotel_id = :hotel_id,
                 room_id = :room_id,
                 check_in_date = :check_in_date,
                 check_out_date = :check_out_date,
                 guests_count = :guests_count,
                 nights = :nights,
                 price_per_night = :price_per_night,
                 total_price = :total_price,
                 special_requests = :special_requests
             WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'hotel_id' => (int) $data['hotel_id'],
            'room_id' => (int) $data['room_id'],
            'check_in_date' => $data['check_in_date'],
            'check_out_date' => $data['check_out_date'],
            'guests_count' => (int) $data['guests_count'],
            'nights' => (int) $data['nights'],
            'price_per_night' => number_format((float) $data['price_per_night'], 2, '.', ''),
            'total_price' => number_format((float) $data['total_price'], 2, '.', ''),
            'special_requests' => $data['special_requests'] ?? null,
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE bookings SET status = :status WHERE id = :id');
        $this->bindValues($stmt, ['status' => $status, 'id' => $id]);
        return $stmt->execute();
    }

    private function buildFilters(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (isset($filters['customer_id']) && $filters['customer_id'] !== null) {
            $conditions[] = 'b.customer_id = :customer_id';
            $params['customer_id'] = (int) $filters['customer_id'];
        }

        if (isset($filters['manager_id']) && $filters['manager_id'] !== null) {
            $conditions[] = 'EXISTS (SELECT 1 FROM hotel_managers hm WHERE hm.hotel_id = b.hotel_id AND hm.manager_id = :manager_id)';
            $params['manager_id'] = (int) $filters['manager_id'];
        }

        if (isset($filters['hotel_id']) && $filters['hotel_id'] !== null) {
            $conditions[] = 'b.hotel_id = :hotel_id';
            $params['hotel_id'] = (int) $filters['hotel_id'];
        }

        if (isset($filters['room_id']) && $filters['room_id'] !== null) {
            $conditions[] = 'b.room_id = :room_id';
            $params['room_id'] = (int) $filters['room_id'];
        }

        if (!empty($filters['status'])) {
            $conditions[] = 'b.status = :status';
            $params['status'] = (string) $filters['status'];
        }

        if (!empty($filters['from_date'])) {
            $conditions[] = 'b.check_in_date >= :from_date';
            $params['from_date'] = (string) $filters['from_date'];
        }

        if (!empty($filters['to_date'])) {
            $conditions[] = 'b.check_out_date <= :to_date';
            $params['to_date'] = (string) $filters['to_date'];
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$whereSql, $params];
    }
}
