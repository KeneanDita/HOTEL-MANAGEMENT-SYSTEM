<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Helpers\Response;
use App\Services\AmenityService;

class AmenityController
{
    private AmenityService $amenityService;

    public function __construct(AmenityService $amenityService)
    {
        $this->amenityService = $amenityService;
    }

    public function index(Request $request): void
    {
        $items = $this->amenityService->list($request->getQuery());
        Response::success('Amenities retrieved successfully.', $items);
    }

    public function show(Request $request): void
    {
        $amenity = $this->amenityService->getById($request->intParam('id'));
        Response::success('Amenity retrieved successfully.', $amenity);
    }

    public function store(Request $request): void
    {
        $amenity = $this->amenityService->create($request->getBody());
        Response::created('Amenity created successfully.', $amenity);
    }

    public function update(Request $request): void
    {
        $amenity = $this->amenityService->update($request->intParam('id'), $request->getBody());
        Response::success('Amenity updated successfully.', $amenity);
    }

    public function destroy(Request $request): void
    {
        $result = $this->amenityService->delete($request->intParam('id'));
        Response::success('Amenity deleted successfully.', $result);
    }

    public function byHotel(Request $request): void
    {
        $items = $this->amenityService->getHotelAmenities($request->intParam('id'), $request->getUser());
        Response::success('Hotel amenities retrieved successfully.', $items);
    }

    public function attachToHotel(Request $request): void
    {
        $items = $this->amenityService->attachToHotel(
            $request->intParam('id'),
            $request->getBody(),
            $request->getUser()
        );
        Response::success('Amenity attached to hotel successfully.', $items);
    }

    public function detachFromHotel(Request $request): void
    {
        $items = $this->amenityService->detachFromHotel(
            $request->intParam('id'),
            $request->intParam('amenityId'),
            $request->getUser()
        );
        Response::success('Amenity removed from hotel successfully.', $items);
    }

    public function syncForHotel(Request $request): void
    {
        $items = $this->amenityService->syncForHotel(
            $request->intParam('id'),
            $request->getBody(),
            $request->getUser()
        );
        Response::success('Hotel amenities updated successfully.', $items);
    }
}
