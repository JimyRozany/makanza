<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\BookingStatus;
use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Rental;
use App\Models\RentPayment;
use App\Models\ViewingAppointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $bookingStatuses = Booking::query()->where('tenant_id', $user->id)
            ->select('status', DB::raw('count(*) as total'))->groupBy('status')
            ->pluck('total', 'status')->map(fn ($count) => (int) $count);
        $bookings = [];
        foreach (BookingStatus::cases() as $case) {
            $bookings[$case->value] = (int) ($bookingStatuses[$case->value] ?? 0);
        }

        $rentalStatuses = Rental::query()->where('student_id', $user->id)
            ->select('status', DB::raw('count(*) as total'))->groupBy('status')
            ->pluck('total', 'status')->map(fn ($count) => (int) $count);
        $rentals = [];
        foreach (RentalStatus::cases() as $case) {
            $rentals[$case->value] = (int) ($rentalStatuses[$case->value] ?? 0);
        }

        $nextPayment = RentPayment::query()
            ->where('student_id', $user->id)
            ->whereIn('status', ['due', 'overdue'])
            ->orderBy('due_date')->first();

        $dueCommission = Commission::query()
            ->where('payer_type', 'student')->where('payer_id', $user->id)->where('status', 'due')
            ->select('currency_code', DB::raw('count(*) as total'), DB::raw('sum(amount) as amount'))
            ->groupBy('currency_code')->get()
            ->map(fn ($row) => ['currency' => $row->currency_code, 'count' => (int) $row->total, 'amount' => (string) $row->amount]);

        return response()->json(['data' => [
            'bookings' => $bookings,
            'rentals' => $rentals,
            'appointments' => [
                'upcoming' => ViewingAppointment::query()
                    ->where('tenant_id', $user->id)
                    ->whereIn('status', ['proposed', 'confirmed'])
                    ->where('starts_at', '>=', now())
                    ->count(),
            ],
            'payments' => [
                'due' => RentPayment::query()->where('student_id', $user->id)->where('status', 'due')->count(),
                'overdue' => RentPayment::query()->where('student_id', $user->id)->where('status', 'overdue')->count(),
                'next' => $nextPayment ? [
                    'id' => $nextPayment->id,
                    'due_date' => $nextPayment->due_date?->toDateString(),
                    'amount' => ['amount' => $nextPayment->amount, 'currency' => $nextPayment->currency_code],
                    'status' => $nextPayment->status->value,
                ] : null,
            ],
            'commissions' => ['due' => $dueCommission],
        ]]);
    }
}
