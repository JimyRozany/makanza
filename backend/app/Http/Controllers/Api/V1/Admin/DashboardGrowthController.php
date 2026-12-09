<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * `GET /admin/dashboard/growth` (7.1): new students, owners, properties and bookings per period.
 * Periods are UTC days, ISO weeks (starting Monday) or calendar months, labelled by their first day.
 * Live aggregate query with a short cache (D53).
 */
class DashboardGrowthController extends Controller
{
    public const DEFAULT_DAYS = 30;

    /** Longest range in days per interval, so a response never holds more than a few hundred periods. */
    public const MAX_DAYS = ['day' => 366, 'week' => 1096, 'month' => 1096];

    public function __invoke(Request $request): JsonResponse
    {
        $unknown = array_diff(array_keys((array) $request->query('filter', [])), ['from', 'to']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['filter' => [__('Unknown filter: :name.', ['name' => implode(', ', $unknown)])]]);
        }

        $request->validate([
            'filter' => ['nullable', 'array'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
            'interval' => ['nullable', Rule::in(array_keys(self::MAX_DAYS))],
        ]);

        $interval = (string) $request->query('interval', 'day');
        $to = CarbonImmutable::parse($request->input('filter.to', now('UTC')->toDateString()), 'UTC')->startOfDay();
        $from = $request->input('filter.from') !== null
            ? CarbonImmutable::parse($request->input('filter.from'), 'UTC')->startOfDay()
            : $to->subDays(self::DEFAULT_DAYS - 1);

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages(['filter.from' => [__('The start date must be on or before the end date.')]]);
        }
        $days = (int) $from->diffInDays($to) + 1;
        if ($days > self::MAX_DAYS[$interval]) {
            throw ValidationException::withMessages(['filter.from' => [
                __('The range may not be longer than :days days for this interval.', ['days' => self::MAX_DAYS[$interval]]),
            ]]);
        }

        $key = sprintf('admin.dashboard.growth.%s.%s.%s', $interval, $from->toDateString(), $to->toDateString());
        $series = Cache::remember($key, DashboardController::CACHE_SECONDS, fn (): array => $this->series($from, $to, $interval));

        return response()->json(['data' => [
            'interval' => $interval,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'series' => $series,
        ]]);
    }

    /**
     * @return list<array{period: string, students: int, owners: int, properties: int, bookings: int}>
     */
    private function series(CarbonImmutable $from, CarbonImmutable $to, string $interval): array
    {
        $periods = [];
        for ($day = $this->periodStart($from, $interval); $day->lessThanOrEqualTo($to); $day = $this->nextPeriod($day, $interval)) {
            $periods[$day->toDateString()] = ['period' => $day->toDateString(), 'students' => 0, 'owners' => 0, 'properties' => 0, 'bookings' => 0];
        }

        $sources = [
            'students' => User::role('tenant'),
            'owners' => User::role('landlord'),
            'properties' => Property::query(),
            'bookings' => Booking::query(),
        ];
        foreach ($sources as $metric => $query) {
            foreach ($this->dailyCounts($query, $from, $to) as $date => $count) {
                $period = $this->periodStart(CarbonImmutable::parse($date, 'UTC'), $interval)->toDateString();
                $periods[$period][$metric] += $count;
            }
        }

        return array_values($periods);
    }

    /**
     * Rows created per UTC day in the range (`DATE()` works on MySQL and SQLite).
     *
     * @param  Builder<Model>  $query
     * @return array<string, int>
     */
    private function dailyCounts(Builder $query, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = $query->getModel()->qualifyColumn('created_at');

        return $query->whereBetween($column, [$from, $to->endOfDay()])
            ->select(DB::raw("DATE($column) as day"), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    private function periodStart(CarbonImmutable $day, string $interval): CarbonImmutable
    {
        return match ($interval) {
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $day->startOfMonth(),
            default => $day->startOfDay(),
        };
    }

    private function nextPeriod(CarbonImmutable $day, string $interval): CarbonImmutable
    {
        return match ($interval) {
            'week' => $day->addWeek(),
            'month' => $day->addMonthNoOverflow(),
            default => $day->addDay(),
        };
    }
}
