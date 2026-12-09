<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\BookingStatus;
use App\Enums\PropertyApprovalStatus;
use App\Enums\RentalListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\ViewingAppointment;
use App\Services\RentableAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, RentableAvailability $availability): JsonResponse
    {
        $user = $request->user();
        $propertyIds = Property::query()->where('landlord_id', $user->id)->pluck('id');

        $properties = Property::query()->whereIn('id', $propertyIds)
            ->select('approval_status', DB::raw('count(*) as total'))
            ->groupBy('approval_status')
            ->pluck('total', 'approval_status')
            ->map(fn ($count) => (int) $count);
        $propertyApproval = [];
        foreach (PropertyApprovalStatus::cases() as $case) {
            $propertyApproval[$case->value] = (int) ($properties[$case->value] ?? 0);
        }

        $rentables = [
            'unit' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
            'room' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
            'bed' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
        ];
        PropertyUnit::query()->whereIn('property_id', $propertyIds)->chunkById(100, function ($units) use (&$rentables, $availability): void {
            foreach ($units as $unit) {
                $type = match ($unit->rental_mode?->value) {
                    'per_room' => 'room',
                    'per_bed' => 'bed',
                    default => 'unit',
                };
                $summary = $availability->unitSummary($unit);
                foreach (['total', 'available', 'reserved', 'occupied'] as $key) {
                    $rentables[$type][$key] += $summary[$key];
                }
            }
        });

        $listingStatuses = RentalListing::query()->where('created_by', $user->id)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);
        $listings = [];
        foreach (RentalListingStatus::cases() as $case) {
            $listings[$case->value] = (int) ($listingStatuses[$case->value] ?? 0);
        }

        $bookingStatuses = Booking::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', $user->id))
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);
        $bookings = [];
        foreach (BookingStatus::cases() as $case) {
            $bookings[$case->value] = (int) ($bookingStatuses[$case->value] ?? 0);
        }

        $upcomingAppointments = ViewingAppointment::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', $user->id))
            ->whereIn('status', ['proposed', 'confirmed'])
            ->where('starts_at', '>=', now())
            ->count();

        $payments = RentPayment::query()
            ->where('owner_id', $user->id)
            ->select('status', DB::raw('count(*) as total'))
            ->whereIn('status', ['due', 'overdue', 'pending_confirmation'])
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);

        return response()->json(['data' => [
            'properties' => ['total' => $propertyIds->count(), 'by_approval' => $propertyApproval],
            'rentables' => $rentables,
            'listings' => $listings,
            'bookings' => $bookings,
            'appointments' => ['upcoming' => $upcomingAppointments],
            'payments' => [
                'due' => (int) ($payments['due'] ?? 0),
                'overdue' => (int) ($payments['overdue'] ?? 0),
                'pending_confirmation' => (int) ($payments['pending_confirmation'] ?? 0),
            ],
        ]]);
    }
}
