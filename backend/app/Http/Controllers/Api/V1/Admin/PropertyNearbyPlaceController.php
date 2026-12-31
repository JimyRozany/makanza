<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\NearbyPlaceResource;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PropertyNearbyPlaceController extends Controller
{
    public function show(Property $property): JsonResponse
    {
        $places = $property->nearbyPlaces()->with('location')->orderBy('nearby_places.name')->get();

        return response()->json(['data' => NearbyPlaceResource::collection($places)->resolve()]);
    }

    public function update(Request $request, Property $property, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate([
            'nearby_places' => ['required', 'array', 'max:100'],
            'nearby_places.*' => ['required', 'array:id,distance_m,walking_minutes'],
            'nearby_places.*.id' => ['required', 'integer', 'distinct', 'exists:nearby_places,id'],
            'nearby_places.*.distance_m' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'nearby_places.*.walking_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1440'],
        ]);

        $sync = collect($validated['nearby_places'])->mapWithKeys(fn (array $item): array => [
            (int) $item['id'] => [
                'distance_m' => $item['distance_m'] ?? null,
                'walking_minutes' => $item['walking_minutes'] ?? null,
            ],
        ])->all();
        $activeCount = NearbyPlace::query()->active()->whereKey(array_keys($sync))->count();
        if ($activeCount !== count($sync)) {
            throw ValidationException::withMessages(['nearby_places' => [__('Every associated nearby place must be active.')]]);
        }

        $places = DB::transaction(function () use ($property, $sync, $audit, $request) {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $before = $lockedProperty->nearbyPlaces()->get()->mapWithKeys(fn (NearbyPlace $place): array => [
                $place->id => ['distance_m' => $place->pivot->distance_m, 'walking_minutes' => $place->pivot->walking_minutes],
            ])->all();
            $lockedProperty->nearbyPlaces()->sync($sync);
            $audit->record('property.nearby_places_synced', $lockedProperty, $before, $sync, $request->user());

            return $lockedProperty->nearbyPlaces()->with('location')->orderBy('nearby_places.name')->get();
        });

        return response()->json(['data' => NearbyPlaceResource::collection($places)->resolve()]);
    }
}
