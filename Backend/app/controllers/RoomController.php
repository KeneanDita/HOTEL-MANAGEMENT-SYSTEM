<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\RoomService;

class RoomController
{
    private RoomService $roomService;

    public function __construct(RoomService $roomService)
    {
        $this->roomService = $roomService;
    }

    public function index(Request $request): void
    {
        $pagination = $request->pagination();
        $result = $this->roomService->list($request->getQuery(), $pagination, $request->getUser());
        Response::paginated(
            'Rooms retrieved successfully.',
            $result['items'],
            $result['total'],
            $pagination['page'],
            $pagination['per_page']
        );
    }

    public function byHotel(Request $request): void
    {
        $pagination = $request->pagination();
        $result = $this->roomService->list(
            $request->getQuery(),
            $pagination,
            $request->getUser(),
            $request->intParam('id')
        );
        Response::paginated(
            'Hotel rooms retrieved successfully.',
            $result['items'],
            $result['total'],
            $pagination['page'],
            $pagination['per_page']
        );
    }

    public function show(Request $request): void
    {
        $room = $this->roomService->getById($request->intParam('id'), $request->getUser());
        Response::success('Room retrieved successfully.', $room);
    }

    public function store(Request $request): void
    {
        $room = $this->roomService->create($request->getBody(), $request->getUser());
        Response::created('Room created successfully.', $room);
    }

    public function update(Request $request): void
    {
        $room = $this->roomService->update($request->intParam('id'), $request->getBody(), $request->getUser());
        Response::success('Room updated successfully.', $room);
    }

    public function destroy(Request $request): void
    {
        $mode = (string) ($request->query('mode', 'delete'));
        $result = $this->roomService->deleteOrDeactivate($request->intParam('id'), $mode, $request->getUser());
        $message = $result['action'] === 'deactivated'
            ? 'Room deactivated successfully.'
            : 'Room deleted successfully.';
        Response::success($message, $result);
    }
}
