<?php

namespace App\Services;

use App\Enums\RentalStatus;
use App\Models\Bed;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Room;
use Illuminate\Support\Facades\Schema;

/** Derived availability: Occupied = active rental, Reserved = upcoming rental, else Available. */
class RentableAvailability
{
    public function state(string $rentableType, int $rentableId): string
    {
        if (! Schema::hasTable('rentals')) {
            return 'available';
        }

        $statuses = Rental::query()
            ->where('rentable_type', $rentableType)
            ->where('rentable_id', $rentableId)
            ->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])
            ->pluck('status');

        if ($statuses->contains(RentalStatus::Active)) {
            return 'occupied';
        }

        return $statuses->contains(RentalStatus::Upcoming) ? 'reserved' : 'available';
    }

    public function isAvailable(string $rentableType, int $rentableId): bool
    {
        return $this->state($rentableType, $rentableId) === 'available';
    }

    public function listingIsAvailable(RentalListing $listing): bool
    {
        return $this->isAvailable($listing->rentable_type, $listing->rentable_id);
    }

    /**
     * @return array{total: int, available: int, reserved: int, occupied: int, state: string, occupants: int, capacity: int|null}
     */
    public function unitSummary(PropertyUnit $unit): array
    {
        $type = match ($unit->rental_mode?->value) {
            'per_room' => 'room',
            'per_bed' => 'bed',
            default => 'unit',
        };

        $rentableIds = match ($type) {
            'room' => $unit->rooms()->where('status', 'active')->pluck('id')->all(),
            'bed' => Bed::query()
                ->whereHas('room', fn ($query) => $query->where('unit_id', $unit->id)->where('status', 'active'))
                ->where('status', 'active')
                ->pluck('id')
                ->all(),
            default => [$unit->id],
        };

        $rentalStatuses = Schema::hasTable('rentals')
            ? Rental::query()
                ->where('rentable_type', $type)
                ->whereIn('rentable_id', $rentableIds)
                ->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])
                ->get(['rentable_id', 'status'])
                ->groupBy('rentable_id')
                ->map(fn ($rentals) => $rentals->contains(fn (Rental $rental) => $rental->status === RentalStatus::Active) ? 'occupied' : 'reserved')
            : collect();

        $available = 0;
        $reserved = 0;
        $occupied = 0;
        foreach ($rentableIds as $rentableId) {
            match ($rentalStatuses[$rentableId] ?? 'available') {
                'occupied' => $occupied++,
                'reserved' => $reserved++,
                default => $available++,
            };
        }
        $total = count($rentableIds);

        $unitState = $available > 0 ? 'available' : ($reserved > 0 ? 'reserved' : ($total > 0 ? 'occupied' : 'available'));

        $occupants = Schema::hasTable('rentals')
            ? (int) Rental::query()->where('unit_id', $unit->id)->where('status', RentalStatus::Active)->sum('occupants_count')
            : 0;

        $capacity = match ($type) {
            'room' => $unit->rooms()->where('status', 'active')->sum('capacity') ?: null,
            'bed' => $total ?: null,
            default => $unit->max_occupants,
        };

        return [
            'total' => $total,
            'available' => $available,
            'reserved' => $reserved,
            'occupied' => $occupied,
            'state' => $unitState,
            'occupants' => $occupants,
            'capacity' => $capacity,
        ];
    }
}
