<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\AvailabilityService;

class AvailabilityController
{
    private AvailabilityService $availabilityService;

    public function __construct(AvailabilityService $availabilityService)
    {
        $this->availabilityService = $availabilityService;
    }

    public function check(Request $request): void
    {
        $result = $this->availabilityService->check($request->getQuery());
        Response::success('Availability checked successfully.', $result);
    }

    public function availableRoomsByHotel(Request $request): void
    {
        $result = $this->availabilityService->getAvailableRoomsForHotel(
            $request->intParam('id'),
            $request->getQuery()
        );
        Response::success('Available rooms retrieved successfully.', $result);
    }
}
