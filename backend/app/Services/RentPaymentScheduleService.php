<?php

namespace App\Services;

use App\Models\Rental;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RentPaymentScheduleService
{
    /** Idempotent: UNIQUE (rental_id, kind, period_start) makes repeated runs safe. */
    public function generateForRental(Rental $rental): int
    {
        $cursor = CarbonImmutable::parse($rental->start_date)->startOfDay();
        $end = CarbonImmutable::parse($rental->end_date)->startOfDay();
        $amount = Money::fromMinor(Money::toMinor($rental->price_amount));
        $created = 0;

        while ($cursor->lessThanOrEqualTo($end)) {
            $periodEnd = $this->periodEnd($cursor, $rental->rental_period);
            if ($periodEnd->greaterThan($end)) {
                $periodEnd = $end;
            }

            $created += DB::table('rent_payments')->insertOrIgnore([
                'rental_id' => $rental->id,
                'student_id' => $rental->student_id,
                'owner_id' => $rental->owner_id,
                'kind' => 'rent',
                'period_start' => $cursor->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'due_date' => $cursor->toDateString(),
                'amount' => $amount,
                'currency_code' => $rental->currency_code,
                'status' => 'due',
                'collected_via_platform' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $cursor = $periodEnd->addDay();
        }

        if ($rental->deposit_amount !== null && Money::toMinor($rental->deposit_amount) > 0) {
            $created += DB::table('rent_payments')->insertOrIgnore([
                'rental_id' => $rental->id,
                'student_id' => $rental->student_id,
                'owner_id' => $rental->owner_id,
                'kind' => 'deposit',
                'period_start' => $rental->start_date->toDateString(),
                'period_end' => null,
                'due_date' => $rental->start_date->toDateString(),
                'amount' => Money::fromMinor(Money::toMinor($rental->deposit_amount)),
                'currency_code' => $rental->currency_code,
                'status' => 'due',
                'collected_via_platform' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $created;
    }

    public function totalRentMinor(Rental $rental): int
    {
        return (int) DB::table('rent_payments')
            ->where('rental_id', $rental->id)
            ->where('kind', 'rent')
            ->pluck('amount')
            ->sum(fn ($amount): int => Money::toMinor($amount));
    }

    private function periodEnd(CarbonImmutable $start, string $period): CarbonImmutable
    {
        return match ($period) {
            'daily' => $start,
            'weekly' => $start->addDays(6),
            'monthly' => $start->addMonthNoOverflow()->subDay(),
            'yearly' => $start->addYearNoOverflow()->subDay(),
            default => $start,
        };
    }
}
