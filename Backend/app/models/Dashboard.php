<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Aggregated real-time dashboard statistics queries for Admin, Manager, and Customer.
 */
class Dashboard extends BaseModel
{
    public function getAdminStats(): array
    {
        $totalUsers = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $totalHotels = (int) $this->pdo->query('SELECT COUNT(*) FROM hotels')->fetchColumn();
        $totalRooms = (int) $this->pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();

        $bookingStmt = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_bookings,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_bookings,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_bookings,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_bookings,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_bookings,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'completed') THEN total_price ELSE 0 END), 0) AS total_revenue
             FROM bookings"
        );
        $bookingRow = $bookingStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $usersByRoleStmt = $this->pdo->query('SELECT role, COUNT(*) AS count FROM users GROUP BY role');
        $usersByRole = ['admin' => 0, 'manager' => 0, 'customer' => 0];
        foreach ($usersByRoleStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $usersByRole[$row['role']] = (int) $row['count'];
        }

        return [
            'total_users' => $totalUsers,
            'users_by_role' => $usersByRole,
            'total_hotels' => $totalHotels,
            'total_rooms' => $totalRooms,
            'total_bookings' => (int) ($bookingRow['total_bookings'] ?? 0),
            'confirmed_bookings' => (int) ($bookingRow['confirmed_bookings'] ?? 0),
            'pending_bookings' => (int) ($bookingRow['pending_bookings'] ?? 0),
            'cancelled_bookings' => (int) ($bookingRow['cancelled_bookings'] ?? 0),
            'completed_bookings' => (int) ($bookingRow['completed_bookings'] ?? 0),
            'total_booking_revenue' => round((float) ($bookingRow['total_revenue'] ?? 0), 2),
        ];
    }

    public function getManagerStats(int $managerId, ?int $hotelId = null): array
    {
        $hotelWhere = 'hm.manager_id = :manager_id';
        $hotelParams = ['manager_id' => $managerId];
        if ($hotelId !== null) {
            $hotelWhere .= ' AND h.id = :hotel_id';
            $hotelParams['hotel_id'] = $hotelId;
        }

        $hotelsStmt = $this->pdo->prepare(
            "SELECT h.id, h.name, h.location, h.city, h.country, h.category, h.star_rating, h.status
             FROM hotel_managers hm
             INNER JOIN hotels h ON h.id = hm.hotel_id
             WHERE {$hotelWhere}
             ORDER BY h.name ASC"
        );
        $this->bindValues($hotelsStmt, $hotelParams);
        $hotelsStmt->execute();
        $assignedHotels = $hotelsStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($assignedHotels === []) {
            return [
                'assigned_hotels_count' => 0,
                'assigned_hotels' => [],
                'total_rooms' => 0,
                'available_rooms' => 0,
                'total_reservations' => 0,
                'pending_reservations' => 0,
                'confirmed_reservations' => 0,
                'cancelled_reservations' => 0,
                'completed_reservations' => 0,
                'booking_revenue' => 0.0,
            ];
        }

        $roomSql = "SELECT
                        COUNT(*) AS total_rooms,
                        SUM(CASE WHEN r.status = 'available' THEN 1 ELSE 0 END) AS available_rooms
                    FROM rooms r
                    INNER JOIN hotel_managers hm ON hm.hotel_id = r.hotel_id
                    WHERE hm.manager_id = :manager_id";
        $roomParams = ['manager_id' => $managerId];
        if ($hotelId !== null) {
            $roomSql .= ' AND r.hotel_id = :hotel_id';
            $roomParams['hotel_id'] = $hotelId;
        }
        $roomStmt = $this->pdo->prepare($roomSql);
        $this->bindValues($roomStmt, $roomParams);
        $roomStmt->execute();
        $roomRow = $roomStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $bookingSql = "SELECT
                           COUNT(*) AS total_reservations,
                           SUM(CASE WHEN b.status = 'pending' THEN 1 ELSE 0 END) AS pending_reservations,
                           SUM(CASE WHEN b.status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_reservations,
                           SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_reservations,
                           SUM(CASE WHEN b.status = 'completed' THEN 1 ELSE 0 END) AS completed_reservations,
                           COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN b.total_price ELSE 0 END), 0) AS booking_revenue
                       FROM bookings b
                       INNER JOIN hotel_managers hm ON hm.hotel_id = b.hotel_id
                       WHERE hm.manager_id = :manager_id";
        $bookingParams = ['manager_id' => $managerId];
        if ($hotelId !== null) {
            $bookingSql .= ' AND b.hotel_id = :hotel_id';
            $bookingParams['hotel_id'] = $hotelId;
        }
        $bookingStmt = $this->pdo->prepare($bookingSql);
        $this->bindValues($bookingStmt, $bookingParams);
        $bookingStmt->execute();
        $bookingRow = $bookingStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'assigned_hotels_count' => count($assignedHotels),
            'assigned_hotels' => $assignedHotels,
            'total_rooms' => (int) ($roomRow['total_rooms'] ?? 0),
            'available_rooms' => (int) ($roomRow['available_rooms'] ?? 0),
            'total_reservations' => (int) ($bookingRow['total_reservations'] ?? 0),
            'pending_reservations' => (int) ($bookingRow['pending_reservations'] ?? 0),
            'confirmed_reservations' => (int) ($bookingRow['confirmed_reservations'] ?? 0),
            'cancelled_reservations' => (int) ($bookingRow['cancelled_reservations'] ?? 0),
            'completed_reservations' => (int) ($bookingRow['completed_reservations'] ?? 0),
            'booking_revenue' => round((float) ($bookingRow['booking_revenue'] ?? 0), 2),
        ];
    }

    public function getCustomerStats(int $customerId): array
    {
        $summaryStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_reservations,
                SUM(CASE WHEN status IN ('pending', 'confirmed') AND check_in_date >= CURDATE() THEN 1 ELSE 0 END) AS upcoming_reservations,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_reservations,
                SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_reservations,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_reservations,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_reservations
             FROM bookings
             WHERE customer_id = :customer_id"
        );
        $this->bindValues($summaryStmt, ['customer_id' => $customerId]);
        $summaryStmt->execute();
        $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $recentStmt = $this->pdo->prepare(
            'SELECT b.id, b.hotel_id, h.name AS hotel_name, b.room_id, r.room_number, r.room_type,
                    b.check_in_date, b.check_out_date, b.guests_count, b.nights,
                    b.total_price, b.status, b.booking_date
             FROM bookings b
             INNER JOIN hotels h ON h.id = b.hotel_id
             INNER JOIN rooms r ON r.id = b.room_id
             WHERE b.customer_id = :customer_id
             ORDER BY b.booking_date DESC, b.id DESC
             LIMIT 10'
        );
        $this->bindValues($recentStmt, ['customer_id' => $customerId]);
        $recentStmt->execute();

        return [
            'total_reservations' => (int) ($summary['total_reservations'] ?? 0),
            'upcoming_reservations' => (int) ($summary['upcoming_reservations'] ?? 0),
            'pending_reservations' => (int) ($summary['pending_reservations'] ?? 0),
            'confirmed_reservations' => (int) ($summary['confirmed_reservations'] ?? 0),
            'completed_reservations' => (int) ($summary['completed_reservations'] ?? 0),
            'cancelled_reservations' => (int) ($summary['cancelled_reservations'] ?? 0),
            'recent_bookings' => $recentStmt->fetchAll(PDO::FETCH_ASSOC),
        ];
    }
}
