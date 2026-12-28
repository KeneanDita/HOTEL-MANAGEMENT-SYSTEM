<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access for users and manager-to-hotel assignments.
 */
class User extends BaseModel
{
    private const PUBLIC_COLUMNS = 'id, full_name, email, role, phone, address, status, created_at, updated_at';

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ', password_hash FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByIdWithPassword(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ', password_hash FROM users WHERE id = :id LIMIT 1'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findPublicById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = :id LIMIT 1'
        );
        $this->bindValues($stmt, ['id' => $id]);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE email = :email AND id <> :exclude_id LIMIT 1'
            );
            $this->bindValues($stmt, ['email' => $email, 'exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
            $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        }
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, phone, address, status)
             VALUES (:full_name, :email, :password_hash, :role, :phone, :address, :status)'
        );
        $this->bindValues($stmt, [
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'password_hash' => $data['password_hash'],
            'role' => $data['role'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'status' => $data['status'] ?? 'active',
        ]);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function updateProfile(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET full_name = :full_name,
                 phone = :phone,
                 address = :address
             WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'full_name' => $data['full_name'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function updateByAdmin(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET full_name = :full_name,
                 email = :email,
                 role = :role,
                 phone = :phone,
                 address = :address,
                 status = :status
             WHERE id = :id'
        );
        $this->bindValues($stmt, [
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'status' => $data['status'],
            'id' => $id,
        ]);
        return $stmt->execute();
    }

    public function updatePassword(int $id, string $passwordHash): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $this->bindValues($stmt, ['password_hash' => $passwordHash, 'id' => $id]);
        return $stmt->execute();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET status = :status WHERE id = :id');
        $this->bindValues($stmt, ['status' => $status, 'id' => $id]);
        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $this->bindValues($stmt, ['id' => $id]);
        return $stmt->execute();
    }

    public function hasBookings(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM bookings WHERE customer_id = :customer_id LIMIT 1');
        $this->bindValues($stmt, ['customer_id' => $userId]);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        [$whereSql, $params] = $this->buildFilters($filters);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM users {$whereSql}");
        $this->bindValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sql = 'SELECT ' . self::PUBLIC_COLUMNS . " FROM users {$whereSql} ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset";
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

    public function getAssignedHotelIds(int $managerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT hotel_id FROM hotel_managers WHERE manager_id = :manager_id ORDER BY hotel_id ASC'
        );
        $this->bindValues($stmt, ['manager_id' => $managerId]);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function getAssignedHotels(int $managerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.id, h.name, h.location, h.city, h.country, h.category, h.star_rating, h.status, hm.assigned_at
             FROM hotel_managers hm
             INNER JOIN hotels h ON h.id = hm.hotel_id
             WHERE hm.manager_id = :manager_id
             ORDER BY h.name ASC'
        );
        $this->bindValues($stmt, ['manager_id' => $managerId]);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function isManagerAssignedToHotel(int $managerId, int $hotelId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM hotel_managers WHERE manager_id = :manager_id AND hotel_id = :hotel_id LIMIT 1'
        );
        $this->bindValues($stmt, ['manager_id' => $managerId, 'hotel_id' => $hotelId]);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    public function syncManagerHotels(int $managerId, array $hotelIds): void
    {
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM hotel_managers WHERE manager_id = :manager_id');
            $this->bindValues($del, ['manager_id' => $managerId]);
            $del->execute();

            if ($hotelIds !== []) {
                $ins = $this->pdo->prepare(
                    'INSERT INTO hotel_managers (hotel_id, manager_id) VALUES (:hotel_id, :manager_id)'
                );
                foreach ($hotelIds as $hotelId) {
                    $this->bindValues($ins, ['hotel_id' => (int) $hotelId, 'manager_id' => $managerId]);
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

    public function findExistingIds(array $ids, ?string $requiredRole = null): array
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

        $sql = 'SELECT id FROM users WHERE id IN (' . implode(', ', $placeholders) . ')';
        if ($requiredRole !== null) {
            $sql .= ' AND role = :role';
            $params['role'] = $requiredRole;
        }

        $stmt = $this->pdo->prepare($sql);
        $this->bindValues($stmt, $params);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function buildFilters(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['role'])) {
            $conditions[] = 'role = :role';
            $params['role'] = $filters['role'];
        }

        if (!empty($filters['status'])) {
            $conditions[] = 'status = :status';
            $params['status'] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $like = '%' . $this->escapeLike((string) $filters['search']) . '%';
            $conditions[] = '(full_name LIKE :search_name ESCAPE \'\\\\\' OR email LIKE :search_email ESCAPE \'\\\\\')';
            $params['search_name'] = $like;
            $params['search_email'] = $like;
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$whereSql, $params];
    }
}
