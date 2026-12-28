<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\HotelService;

class HotelController
{
    private HotelService $hotelService;

    public function __construct(HotelService $hotelService)
    {
        $this->hotelService = $hotelService;
    }

    public function index(Request $request): void
    {
        $pagination = $request->pagination();
        $result = $this->hotelService->list($request->getQuery(), $pagination, $request->getUser());
        Response::paginated(
            'Hotels retrieved successfully.',
            $result['items'],
            $result['total'],
            $pagination['page'],
            $pagination['per_page']
        );
    }

    public function show(Request $request): void
    {
        $hotel = $this->hotelService->getById($request->intParam('id'), $request->getUser());
        Response::success('Hotel retrieved successfully.', $hotel);
    }

    public function store(Request $request): void
    {
        $hotel = $this->hotelService->create(
            $request->getBody(),
            $request->file('image'),
            $request->getUser()
        );
        Response::created('Hotel created successfully.', $hotel);
    }

    public function update(Request $request): void
    {
        $hotel = $this->hotelService->update(
            $request->intParam('id'),
            $request->getBody(),
            $request->file('image'),
            $request->getUser()
        );
        Response::success('Hotel updated successfully.', $hotel);
    }

    public function uploadImage(Request $request): void
    {
        $hotel = $this->hotelService->uploadImage(
            $request->intParam('id'),
            $request->file('image'),
            $request->getUser()
        );
        Response::success('Hotel image uploaded successfully.', $hotel);
    }

    public function destroy(Request $request): void
    {
        $mode = (string) ($request->query('mode', 'delete'));
        $result = $this->hotelService->deleteOrDeactivate($request->intParam('id'), $mode);
        $message = $result['action'] === 'deactivated'
            ? 'Hotel deactivated successfully.'
            : 'Hotel deleted successfully.';
        Response::success($message, $result);
    }

    public function managers(Request $request): void
    {
        $managers = $this->hotelService->getManagers($request->intParam('id'));
        Response::success('Hotel managers retrieved successfully.', $managers);
    }

    public function syncManagers(Request $request): void
    {
        $managers = $this->hotelService->syncManagers($request->intParam('id'), $request->getBody());
        Response::success('Hotel managers updated successfully.', $managers);
    }
}
