<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access for amenities and hotel_amenities pivot relationships.
 */
class Amenity extends BaseModel
{
    public function findAll(?string $search = null): array
    {
        if ($search !== null && $search !== '') {
            $stmt = $this->pdo->prepare(
                "SELECT a.*,
                        (SELECT COUNT(*) FROM hotel_amenities ha WHERE ha.amenity_id = a.id) AS hotels_count
                 FROM amenities a
                 WHERE a.name LIKE :q1 ESCAPE '\\\\' OR a.description LIKE :q2 ESCAPE '\\\\'
                 ORDER BY a.name ASC"
            );
            $like = '%' . $this->escapeLike($search) . '%';
            $this->bindValues($stmt, ['q1' => $like, 'q2' => $like]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT a.*,
                        (SELECT COUNT(*) FROM hotel_amenities ha WHERE ha.amenity_id = a.id) AS hotels_count
                 FROM amenities a
                 ORDER BY a.name ASC'
            );
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*,
                    (SELECT COUNT(*) FROM hotel_amenities ha WHERE ha.amenity_id = a.id) AS hotels_count
             FROM amenities a
             WHERE a.id = :id
             LIMIT 1'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function nameExists(string $name, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM amenities WHERE LOWER(name) = LOWER(:name) AND id <> :exclude_id LIMIT 1'
            );
            $this->bindValues($stmt, ['name' => $name, 'exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM amenities WHERE LOWER(name) = LOWER(:name) LIMIT 1'
            );
            $this->bindValues($stmt, ['name' => $name]);
        }
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO amenities (name, description, icon) VALUES (:name, :description, :icon)'
        );
        $this->bindValues($stmt, [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
        ]);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE amenities SET name = :name, description = :description, icon = :icon WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM amenities WHERE id = :id');
        $this->bindValues($stmt, ['id' => $id]);
        return $stmt->execute();
    }

    public function findByHotel(int $hotelId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.name, a.description, a.icon, ha.created_at AS attached_at
             FROM hotel_amenities ha
             INNER JOIN amenities a ON a.id = ha.amenity_id
             WHERE ha.hotel_id = :hotel_id
             ORDER BY a.name ASC'
        );
        $this->bindValues($stmt, ['hotel_id' => $hotelId]);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function attachToHotel(int $hotelId, int $amenityId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO hotel_amenities (hotel_id, amenity_id) VALUES (:hotel_id, :amenity_id)'
        );
        $this->bindValues($stmt, ['hotel_id' => $hotelId, 'amenity_id' => $amenityId]);
        $stmt->execute();
    }

    public function detachFromHotel(int $hotelId, int $amenityId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM hotel_amenities WHERE hotel_id = :hotel_id AND amenity_id = :amenity_id'
        );
        $this->bindValues($stmt, ['hotel_id' => $hotelId, 'amenity_id' => $amenityId]);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    public function syncForHotel(int $hotelId, array $amenityIds): void
    {
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM hotel_amenities WHERE hotel_id = :hotel_id');
            $this->bindValues($del, ['hotel_id' => $hotelId]);
            $del->execute();

            if ($amenityIds !== []) {
                $ins = $this->pdo->prepare(
                    'INSERT INTO hotel_amenities (hotel_id, amenity_id) VALUES (:hotel_id, :amenity_id)'
                );
                foreach ($amenityIds as $amenityId) {
                    $this->bindValues($ins, ['hotel_id' => $hotelId, 'amenity_id' => (int) $amenityId]);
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

        $stmt = $this->pdo->prepare('SELECT id FROM amenities WHERE id IN (' . implode(', ', $placeholders) . ')');
        $this->bindValues($stmt, $params);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
