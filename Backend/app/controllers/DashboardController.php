<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\DashboardService;

class DashboardController
{
    private DashboardService $dashboardService;

    public function __construct(DashboardService $dashboardService)
    {
        $this->dashboardService = $dashboardService;
    }

    public function index(Request $request): void
    {
        $stats = $this->dashboardService->forUser($request->getUser(), $request->getQuery());
        Response::success('Dashboard statistics retrieved successfully.', $stats);
    }

    public function admin(Request $request): void
    {
        Response::success('Admin dashboard statistics retrieved successfully.', $this->dashboardService->admin());
    }

    public function manager(Request $request): void
    {
        $stats = $this->dashboardService->manager($request->getUser(), $request->getQuery());
        Response::success('Manager dashboard statistics retrieved successfully.', $stats);
    }

    public function customer(Request $request): void
    {
        $stats = $this->dashboardService->customer($request->getUser());
        Response::success('Customer dashboard statistics retrieved successfully.', $stats);
    }
}
