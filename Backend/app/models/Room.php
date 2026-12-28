<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access for rooms and date-based availability queries.
 */
class Room extends BaseModel
{
    private const SORT_ALLOWLIST = [
        'price_asc' => 'r.price_per_night ASC, r.id ASC',
        'price_desc' => 'r.price_per_night DESC, r.id ASC',
        'occupancy_desc' => 'r.max_occupancy DESC, r.price_per_night ASC',
        'room_number_asc' => 'r.room_number ASC',
        'newest' => 'r.created_at DESC, r.id DESC',
    ];

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, h.name AS hotel_name, h.location AS hotel_location,
                    h.city AS hotel_city, h.country AS hotel_country, h.status AS hotel_status
             FROM rooms r
             INNER JOIN hotels h ON h.id = r.hotel_id
             WHERE r.id = :id
             LIMIT 1'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Fetches and locks a room row inside an active transaction to prevent double bookings.
     */
    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, h.name AS hotel_name, h.status AS hotel_status
             FROM rooms r
             INNER JOIN hotels h ON h.id = r.hotel_id
             WHERE r.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function roomNumberExists(int $hotelId, string $roomNumber, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM rooms WHERE hotel_id = :hotel_id AND room_number = :room_number AND id <> :exclude_id LIMIT 1'
            );
            $this->bindValues($stmt, [
                'hotel_id' => $hotelId,
                'room_number' => $roomNumber,
                'exclude_id' => $excludeId,
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM rooms WHERE hotel_id = :hotel_id AND room_number = :room_number LIMIT 1'
            );
            $this->bindValues($stmt, [
                'hotel_id' => $hotelId,
                'room_number' => $roomNumber,
            ]);
        }
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        [$whereSql, $params] = $this->buildFilters($filters);

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM rooms r INNER JOIN hotels h ON h.id = r.hotel_id {$whereSql}"
        );
        $this->bindValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sortKey = (string) ($filters['sort'] ?? 'newest');
        $orderBy = self::SORT_ALLOWLIST[$sortKey] ?? self::SORT_ALLOWLIST['newest'];

        $sql = "SELECT r.*, h.name AS hotel_name, h.location AS hotel_location,
                       h.city AS hotel_city, h.country AS hotel_country, h.status AS hotel_status
                FROM rooms r
                INNER JOIN hotels h ON h.id = r.hotel_id
                {$whereSql}
                ORDER BY {$orderBy}
                LIMIT :limit OFFSET :offset";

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

    /**
     * Returns rooms in a hotel that have no overlapping pending/confirmed bookings
     * in the half-open interval [checkIn, checkOut).
     */
    public function findAvailableByHotel(
        int $hotelId,
        string $checkIn,
        string $checkOut,
        array $filters = []
    ): array {
        $conditions = [
            'r.hotel_id = :hotel_id',
            'h.status = :hotel_status',
            'r.status = :room_status',
            "NOT EXISTS (
                SELECT 1 FROM bookings b
                WHERE b.room_id = r.id
                  AND b.status IN ('pending', 'confirmed')
                  AND b.check_in_date < :check_out
                  AND b.check_out_date > :check_in
            )",
        ];

        $params = [
            'hotel_id' => $hotelId,
            'hotel_status' => 'active',
            'room_status' => 'available',
            'check_out' => $checkOut,
            'check_in' => $checkIn,
        ];

        if (isset($filters['guests']) && $filters['guests'] !== null) {
            $conditions[] = 'r.max_occupancy >= :guests';
            $params['guests'] = (int) $filters['guests'];
        }

        if (!empty($filters['room_type'])) {
            $conditions[] = 'LOWER(r.room_type) = LOWER(:room_type)';
            $params['room_type'] = (string) $filters['room_type'];
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== null) {
            $conditions[] = 'r.price_per_night >= :min_price';
            $params['min_price'] = (string) $filters['min_price'];
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== null) {
            $conditions[] = 'r.price_per_night <= :max_price';
            $params['max_price'] = (string) $filters['max_price'];
        }

        $sql = 'SELECT r.*, h.name AS hotel_name, h.city AS hotel_city, h.country AS hotel_country
                FROM rooms r
                INNER JOIN hotels h ON h.id = r.hotel_id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY r.price_per_night ASC, r.room_number ASC';

        $stmt = $this->pdo->prepare($sql);
        $this->bindValues($stmt, $params);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rooms (
                hotel_id, room_number, room_type, description,
                max_occupancy, bed_configuration, price_per_night, status
             ) VALUES (
                :hotel_id, :room_number, :room_type, :description,
                :max_occupancy, :bed_configuration, :price_per_night, :status
             )'
        );
        $this->bindValues($stmt, [
            'hotel_id' => (int) $data['hotel_id'],
            'room_number' => $data['room_number'],
            'room_type' => $data['room_type'],
            'description' => $data['description'] ?? null,
            'max_occupancy' => (int) $data['max_occupancy'],
            'bed_configuration' => $data['bed_configuration'],
            'price_per_night' => number_format((float) $data['price_per_night'], 2, '.', ''),
            'status' => $data['status'] ?? 'available',
        ]);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rooms
             SET hotel_id = :hotel_id,
                 room_number = :room_number,
                 room_type = :room_type,
                 description = :description,
                 max_occupancy = :max_occupancy,
                 bed_configuration = :bed_configuration,
                 price_per_night = :price_per_night,
                 status = :status
             WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'hotel_id' => (int) $data['hotel_id'],
            'room_number' => $data['room_number'],
            'room_type' => $data['room_type'],
            'description' => $data['description'] ?? null,
            'max_occupancy' => (int) $data['max_occupancy'],
            'bed_configuration' => $data['bed_configuration'],
            'price_per_night' => number_format((float) $data['price_per_night'], 2, '.', ''),
            'status' => $data['status'],
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE rooms SET status = :status WHERE id = :id');
        $this->bindValues($stmt, ['status' => $status, 'id' => $id]);
        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM rooms WHERE id = :id');
        $this->bindValues($stmt, ['id' => $id]);
        return $stmt->execute();
    }

    public function hasBookings(int $roomId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM bookings WHERE room_id = :room_id LIMIT 1');
        $this->bindValues($stmt, ['room_id' => $roomId]);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    private function buildFilters(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['only_public'])) {
            $conditions[] = 'h.status = :hotel_active_status';
            $conditions[] = 'r.status <> :room_inactive_status';
            $params['hotel_active_status'] = 'active';
            $params['room_inactive_status'] = 'inactive';
        }

        if (isset($filters['hotel_id']) && $filters['hotel_id'] !== null) {
            $conditions[] = 'r.hotel_id = :hotel_id';
            $params['hotel_id'] = (int) $filters['hotel_id'];
        }

        if (!empty($filters['room_type'])) {
            $conditions[] = 'LOWER(r.room_type) = LOWER(:room_type)';
            $params['room_type'] = (string) $filters['room_type'];
        }

        if (!empty($filters['status'])) {
            $conditions[] = 'r.status = :status';
            $params['status'] = (string) $filters['status'];
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== null) {
            $conditions[] = 'r.price_per_night >= :min_price';
            $params['min_price'] = (string) $filters['min_price'];
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== null) {
            $conditions[] = 'r.price_per_night <= :max_price';
            $params['max_price'] = (string) $filters['max_price'];
        }

        if (isset($filters['min_occupancy']) && $filters['min_occupancy'] !== null) {
            $conditions[] = 'r.max_occupancy >= :min_occupancy';
            $params['min_occupancy'] = (int) $filters['min_occupancy'];
        }

        if (!empty($filters['search'])) {
            $like = '%' . $this->escapeLike((string) $filters['search']) . '%';
            $conditions[] = "(r.room_number LIKE :q1 ESCAPE '\\\\' OR r.room_type LIKE :q2 ESCAPE '\\\\' OR r.description LIKE :q3 ESCAPE '\\\\' OR h.name LIKE :q4 ESCAPE '\\\\')";
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$whereSql, $params];
    }
}
