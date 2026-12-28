<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access for hotels and manager assignment queries.
 */
class Hotel extends BaseModel
{
    private const SORT_ALLOWLIST = [
        'name_asc' => 'h.name ASC',
        'name_desc' => 'h.name DESC',
        'rating_desc' => 'h.star_rating DESC, h.name ASC',
        'rating_asc' => 'h.star_rating ASC, h.name ASC',
        'newest' => 'h.created_at DESC, h.id DESC',
    ];

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.*,
                    (SELECT COUNT(*) FROM rooms r WHERE r.hotel_id = h.id) AS total_rooms,
                    (SELECT MIN(r.price_per_night) FROM rooms r WHERE r.hotel_id = h.id AND r.status = \'available\') AS min_price,
                    (SELECT MAX(r.price_per_night) FROM rooms r WHERE r.hotel_id = h.id AND r.status = \'available\') AS max_price
             FROM hotels h
             WHERE h.id = :id
             LIMIT 1'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        [$whereSql, $params] = $this->buildFilters($filters);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM hotels h {$whereSql}");
        $this->bindValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sortKey = (string) ($filters['sort'] ?? 'newest');
        $orderBy = self::SORT_ALLOWLIST[$sortKey] ?? self::SORT_ALLOWLIST['newest'];

        $sql = "SELECT h.*,
                       (SELECT COUNT(*) FROM rooms r WHERE r.hotel_id = h.id) AS total_rooms,
                       (SELECT MIN(r.price_per_night) FROM rooms r WHERE r.hotel_id = h.id AND r.status = 'available') AS min_price,
                       (SELECT MAX(r.price_per_night) FROM rooms r WHERE r.hotel_id = h.id AND r.status = 'available') AS max_price
                FROM hotels h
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

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO hotels (
                name, description, location, address, city, country,
                contact_number, email, category, star_rating, image_path, status, created_by
             ) VALUES (
                :name, :description, :location, :address, :city, :country,
                :contact_number, :email, :category, :star_rating, :image_path, :status, :created_by
             )'
        );
        $this->bindValues($stmt, [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'location' => $data['location'],
            'address' => $data['address'],
            'city' => $data['city'],
            'country' => $data['country'],
            'contact_number' => $data['contact_number'],
            'email' => $data['email'],
            'category' => $data['category'],
            'star_rating' => (int) $data['star_rating'],
            'image_path' => $data['image_path'] ?? null,
            'status' => $data['status'] ?? 'active',
            'created_by' => $data['created_by'] ?? null,
        ]);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE hotels
             SET name = :name,
                 description = :description,
                 location = :location,
                 address = :address,
                 city = :city,
                 country = :country,
                 contact_number = :contact_number,
                 email = :email,
                 category = :category,
                 star_rating = :star_rating,
                 image_path = :image_path,
                 status = :status
             WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'location' => $data['location'],
            'address' => $data['address'],
            'city' => $data['city'],
            'country' => $data['country'],
            'contact_number' => $data['contact_number'],
            'email' => $data['email'],
            'category' => $data['category'],
            'star_rating' => (int) $data['star_rating'],
            'image_path' => $data['image_path'] ?? null,
            'status' => $data['status'],
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function updateImage(int $id, ?string $imagePath): bool
    {
        $stmt = $this->pdo->prepare('UPDATE hotels SET image_path = :image_path WHERE id = :id');
        $this->bindValues($stmt, ['image_path' => $imagePath, 'id' => $id]);
        return $stmt->execute();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE hotels SET status = :status WHERE id = :id');
        $this->bindValues($stmt, ['status' => $status, 'id' => $id]);
        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM hotels WHERE id = :id');
        $this->bindValues($stmt, ['id' => $id]);
        return $stmt->execute();
    }

    public function hasRooms(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM rooms WHERE hotel_id = :hotel_id LIMIT 1');
        $this->bindValues($stmt, ['hotel_id' => $hotelId]);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function hasBookings(int $hotelId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM bookings WHERE hotel_id = :hotel_id LIMIT 1');
        $this->bindValues($stmt, ['hotel_id' => $hotelId]);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function getManagers(int $hotelId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.status, hm.assigned_at
             FROM hotel_managers hm
             INNER JOIN users u ON u.id = hm.manager_id
             WHERE hm.hotel_id = :hotel_id
             ORDER BY u.full_name ASC'
        );
        $this->bindValues($stmt, ['hotel_id' => $hotelId]);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function syncManagers(int $hotelId, array $managerIds): void
    {
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM hotel_managers WHERE hotel_id = :hotel_id');
            $this->bindValues($del, ['hotel_id' => $hotelId]);
            $del->execute();

            if ($managerIds !== []) {
                $ins = $this->pdo->prepare(
                    'INSERT INTO hotel_managers (hotel_id, manager_id) VALUES (:hotel_id, :manager_id)'
                );
                foreach ($managerIds as $managerId) {
                    $this->bindValues($ins, ['hotel_id' => $hotelId, 'manager_id' => (int) $managerId]);
                    $ins->execute();
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function findExistingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $key = 'id_' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = (int) $id;
        }

        $stmt = $this->pdo->prepare('SELECT id FROM hotels WHERE id IN (' . implode(', ', $placeholders) . ')');
        $this->bindValues($stmt, $params);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function buildFilters(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['only_active'])) {
            $conditions[] = 'h.status = :active_status';
            $params['active_status'] = 'active';
        } elseif (!empty($filters['status'])) {
            $conditions[] = 'h.status = :status';
            $params['status'] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $like = '%' . $this->escapeLike((string) $filters['search']) . '%';
            $conditions[] = "(h.name LIKE :search_name ESCAPE '\\\\' OR h.description LIKE :search_desc ESCAPE '\\\\')";
            $params['search_name'] = $like;
            $params['search_desc'] = $like;
        }

        if (!empty($filters['location'])) {
            $like = '%' . $this->escapeLike((string) $filters['location']) . '%';
            $conditions[] = "(h.location LIKE :loc_1 ESCAPE '\\\\' OR h.city LIKE :loc_2 ESCAPE '\\\\' OR h.country LIKE :loc_3 ESCAPE '\\\\')";
            $params['loc_1'] = $like;
            $params['loc_2'] = $like;
            $params['loc_3'] = $like;
        }

        if (!empty($filters['city'])) {
            $conditions[] = "h.city LIKE :city ESCAPE '\\\\'";
            $params['city'] = '%' . $this->escapeLike((string) $filters['city']) . '%';
        }

        if (!empty($filters['country'])) {
            $conditions[] = "h.country LIKE :country ESCAPE '\\\\'";
            $params['country'] = '%' . $this->escapeLike((string) $filters['country']) . '%';
        }

        if (!empty($filters['category'])) {
            $conditions[] = 'LOWER(h.category) = LOWER(:category)';
            $params['category'] = (string) $filters['category'];
        }

        if (isset($filters['star_rating']) && $filters['star_rating'] !== null) {
            $conditions[] = 'h.star_rating = :star_rating';
            $params['star_rating'] = (int) $filters['star_rating'];
        }

        if (isset($filters['min_rating']) && $filters['min_rating'] !== null) {
            $conditions[] = 'h.star_rating >= :min_rating';
            $params['min_rating'] = (int) $filters['min_rating'];
        }

        if (isset($filters['manager_id']) && $filters['manager_id'] !== null) {
            $conditions[] = 'EXISTS (SELECT 1 FROM hotel_managers hm WHERE hm.hotel_id = h.id AND hm.manager_id = :manager_id)';
            $params['manager_id'] = (int) $filters['manager_id'];
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$whereSql, $params];
    }
}
