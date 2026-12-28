<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\BookingService;

class BookingController
{
    private BookingService $bookingService;

    public function __construct(BookingService $bookingService)
    {
        $this->bookingService = $bookingService;
    }

    public function index(Request $request): void
    {
        $pagination = $request->pagination();
        $result = $this->bookingService->list($request->getQuery(), $pagination, $request->getUser());
        Response::paginated(
            'Bookings retrieved successfully.',
            $result['items'],
            $result['total'],
            $pagination['page'],
            $pagination['per_page']
        );
    }

    public function show(Request $request): void
    {
        $booking = $this->bookingService->getById($request->intParam('id'), $request->getUser());
        Response::success('Booking retrieved successfully.', $booking);
    }

    public function store(Request $request): void
    {
        $booking = $this->bookingService->create($request->getBody(), $request->getUser());
        Response::created('Booking created successfully.', $booking);
    }

    public function update(Request $request): void
    {
        $booking = $this->bookingService->update(
            $request->intParam('id'),
            $request->getBody(),
            $request->getUser()
        );
        Response::success('Booking updated successfully.', $booking);
    }

    public function updateStatus(Request $request): void
    {
        $booking = $this->bookingService->updateStatus(
            $request->intParam('id'),
            $request->getBody(),
            $request->getUser()
        );
        Response::success('Booking status updated successfully.', $booking);
    }

    public function destroy(Request $request): void
    {
        $booking = $this->bookingService->cancel($request->intParam('id'), $request->getUser());
        Response::success('Booking cancelled successfully.', $booking);
    }
}
