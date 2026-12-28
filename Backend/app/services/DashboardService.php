<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Models\Dashboard;
use App\Models\User;

/**
 * Provides role-specific dashboard statistics backed by live MySQL queries.
 */
class DashboardService
{
    private Dashboard $dashboardModel;
    private User $userModel;

    public function __construct(Dashboard $dashboardModel, User $userModel)
    {
        $this->dashboardModel = $dashboardModel;
        $this->userModel = $userModel;
    }

    public function forUser(array $user, array $query = []): array
    {
        return match ($user['role']) {
            'admin' => $this->admin(),
            'manager' => $this->manager($user, $query),
            default => $this->customer($user),
        };
    }

    public function admin(): array
    {
        return $this->dashboardModel->getAdminStats();
    }

    public function manager(array $user, array $query = []): array
    {
        $targetManagerId = (int) $user['id'];
        if ($user['role'] === 'admin' && isset($query['manager_id']) && $query['manager_id'] !== '') {
            if (filter_var($query['manager_id'], FILTER_VALIDATE_INT) === false || (int) $query['manager_id'] < 1) {
                throw AppException::badRequest('Invalid manager_id filter.');
            }
            $targetManagerId = (int) $query['manager_id'];
        }

        $hotelId = null;
        if (isset($query['hotel_id']) && $query['hotel_id'] !== '') {
            if (filter_var($query['hotel_id'], FILTER_VALIDATE_INT) === false || (int) $query['hotel_id'] < 1) {
                throw AppException::badRequest('Invalid hotel_id filter.');
            }
            $hotelId = (int) $query['hotel_id'];
            if (
                $user['role'] === 'manager' &&
                !$this->userModel->isManagerAssignedToHotel($targetManagerId, $hotelId)
            ) {
                throw AppException::forbidden('You are not assigned to this hotel.');
            }
        }

        return $this->dashboardModel->getManagerStats($targetManagerId, $hotelId);
    }

    public function customer(array $user): array
    {
        $stats = $this->dashboardModel->getCustomerStats((int) $user['id']);
        $stats['recent_bookings'] = array_map(static function (array $booking): array {
            $booking['id'] = (int) $booking['id'];
            $booking['hotel_id'] = (int) $booking['hotel_id'];
            $booking['room_id'] = (int) $booking['room_id'];
            $booking['guests_count'] = (int) $booking['guests_count'];
            $booking['nights'] = (int) $booking['nights'];
            $booking['total_price'] = round((float) $booking['total_price'], 2);
            return $booking;
        }, $stats['recent_bookings']);

        return [
            'profile' => [
                'id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'phone' => $user['phone'],
                'address' => $user['address'],
                'status' => $user['status'],
                'created_at' => $user['created_at'],
            ],
            'stats' => $stats,
        ];
    }
}
