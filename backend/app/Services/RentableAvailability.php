<?php

namespace App\Services;

use App\Enums\ListingPurpose;
use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\Bed;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Room;

/** Derived availability: Occupied = active rental, Reserved = upcoming rental, else Available. */
class RentableAvailability
{
    public function state(string $rentableType, int $rentableId): string
    {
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

    /**
     * Stage R: a sale listing is always available; a rent listing while its whole unit, or one of its active
     * priced rooms/beds (D93), is free.
     */
    public function listingIsAvailable(RentalListing $listing): bool
    {
        if ($listing->purpose === ListingPurpose::Sale) {
            return true;
        }
        $unit = $listing->unit()->first();
        if ($unit === null) {
            return false;
        }

        return match ($unit->rental_mode) {
            RentalMode::PerRoom => Room::query()->where('unit_id', $unit->id)->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                ->pluck('id')->contains(fn (int $id): bool => $this->isAvailable('room', $id)),
            RentalMode::PerBed => Bed::query()->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                ->whereHas('room', fn ($room) => $room->where('unit_id', $unit->id)->where('status', RecordStatus::Active))
                ->pluck('id')->contains(fn (int $id): bool => $this->isAvailable('bed', $id)),
            default => $this->isAvailable('unit', $unit->id),
        };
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

        $rentalStatuses = Rental::query()
            ->where('rentable_type', $type)
            ->whereIn('rentable_id', $rentableIds)
            ->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])
            ->get(['rentable_id', 'status'])
            ->groupBy('rentable_id')
            ->map(fn ($rentals) => $rentals->contains(fn (Rental $rental) => $rental->status === RentalStatus::Active) ? 'occupied' : 'reserved');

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

        $occupants = (int) Rental::query()->where('unit_id', $unit->id)->where('status', RentalStatus::Active)->sum('occupants_count');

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
