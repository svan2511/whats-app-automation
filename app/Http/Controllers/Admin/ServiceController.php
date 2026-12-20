<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceController extends Controller
{
    /**
     * List all services with their bookings count.
     */
    public function index(): AnonymousResourceCollection
    {
        $services = Service::query()
            ->withCount('bookings')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return ServiceResource::collection($services);
    }

    /**
     * Create a new service.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $service = Service::query()->create([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'duration_minutes' => $validated['duration_minutes'],
            'price' => $validated['price'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return (new ServiceResource($service))
            ->additional(['message' => 'Service created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an existing service.
     */
    public function update(Request $request, Service $service): ServiceResource
    {
        $validated = $request->validate($this->rules(partial: true));

        $service->update($validated);

        return (new ServiceResource($service->loadCount('bookings')))
            ->additional(['message' => 'Service updated successfully.']);
    }

    /**
     * Toggle a service's active status.
     */
    public function toggle(Service $service): ServiceResource
    {
        $service->update(['is_active' => ! $service->is_active]);

        return (new ServiceResource($service->loadCount('bookings')))
            ->additional([
                'message' => $service->is_active ? 'Service activated.' : 'Service deactivated.',
            ]);
    }

    /**
     * Delete a service that has no bookings.
     */
    public function destroy(Service $service): JsonResponse
    {
        if ($service->bookings()->exists()) {
            return response()->json([
                'message' => 'This service has bookings and cannot be deleted. Deactivate it instead.',
            ], 422);
        }

        $service->delete();

        return response()->json(['message' => 'Service deleted successfully.']);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:100'],
            'category' => [...$required, 'string', 'max:50'],
            'duration_minutes' => [...$required, 'integer', 'min:5', 'max:480'],
            'price' => [...$required, 'numeric', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
