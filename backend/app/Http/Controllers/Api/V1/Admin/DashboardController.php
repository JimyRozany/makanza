<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\BookingStatus;
use App\Enums\PropertyApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use App\Services\RentableAvailability;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, RentableAvailability $availability, SettingsRegistry $settings): JsonResponse
    {
        $propertyApproval = [];
        $rows = Property::query()->select('approval_status', DB::raw('count(*) as total'))
            ->groupBy('approval_status')->pluck('total', 'approval_status');
        foreach (PropertyApprovalStatus::cases() as $case) {
            $propertyApproval[$case->value] = (int) ($rows[$case->value] ?? 0);
        }

        $bookingStatuses = [];
        $rows = Booking::query()->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')->pluck('total', 'status');
        foreach (BookingStatus::cases() as $case) {
            $bookingStatuses[$case->value] = (int) ($rows[$case->value] ?? 0);
        }

        $rentables = [
            'unit' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
            'room' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
            'bed' => ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0],
        ];
        PropertyUnit::query()->chunkById(100, function ($units) use (&$rentables, $availability): void {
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

        $data = [
            'users' => [
                'students' => User::role('tenant')->count(),
                'owners' => User::role('landlord')->count(),
            ],
            'properties' => ['total' => array_sum($propertyApproval), 'by_approval' => $propertyApproval],
            'rentables' => $rentables,
            'bookings' => $bookingStatuses,
            'listings' => [
                'published' => RentalListing::query()->where('status', 'published')->count(),
                'pending_review' => RentalListing::query()->where('status', 'pending_review')->count(),
            ],
        ];

        if ($request->user()->can('dashboard.financial')) {
            $configured = is_string($settings->value('commission.payer'))
                && is_string($settings->value('commission.type'))
                && is_string($settings->value('commission.due_trigger'));

            $revenue = Commission::query()
                ->where('status', 'collected')
                ->select('currency_code', DB::raw('SUM(amount) as amount'), DB::raw('COUNT(*) as total'))
                ->groupBy('currency_code')
                ->orderBy('currency_code')
                ->get()
                ->map(fn ($row): array => [
                    'currency' => $row->currency_code,
                    'collected' => (string) $row->amount,
                    'count' => (int) $row->total,
                ])->values();

            $data['revenue'] = ['by_currency' => $revenue];
            $data['warnings'] = $configured ? [] : ['commission_settings_unset'];
        }

        return response()->json(['data' => $data]);
    }
}
