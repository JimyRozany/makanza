<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Date range + interval for admin analytics (7.1 growth, 7.4 reports). Dates are UTC days; periods are
 * days, ISO weeks (Monday) or calendar months labelled by their first day.
 */
final class AnalyticsRange
{
    public const DEFAULT_DAYS = 30;

    /** Longest range in days per interval. */
    public const MAX_DAYS = ['day' => 366, 'week' => 1096, 'month' => 1096];

    private function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to, public readonly string $interval) {}

    public static function make(?string $from, ?string $to, ?string $interval): self
    {
        $interval ??= 'day';
        if (! array_key_exists($interval, self::MAX_DAYS)) {
            throw ValidationException::withMessages(['interval' => [__('The selected interval is invalid.')]]);
        }
        $end = CarbonImmutable::parse($to ?? now('UTC')->toDateString(), 'UTC')->startOfDay();
        $start = $from !== null ? CarbonImmutable::parse($from, 'UTC')->startOfDay() : $end->subDays(self::DEFAULT_DAYS - 1);
        if ($start->greaterThan($end)) {
            throw ValidationException::withMessages(['filter.from' => [__('The start date must be on or before the end date.')]]);
        }
        if ((int) $start->diffInDays($end) + 1 > self::MAX_DAYS[$interval]) {
            throw ValidationException::withMessages(['filter.from' => [
                __('The range may not be longer than :days days for this interval.', ['days' => self::MAX_DAYS[$interval]]),
            ]]);
        }

        return new self($start, $end, $interval);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} inclusive bounds for `whereBetween`. */
    public function bounds(): array
    {
        return [$this->from, $this->to->endOfDay()];
    }

    /** @return list<string> period labels (first day of each period) covering the range. */
    public function periods(): array
    {
        $out = [];
        for ($day = $this->periodStart($this->from); $day->lessThanOrEqualTo($this->to); $day = $this->next($day)) {
            $out[] = $day->toDateString();
        }

        return $out;
    }

    /** Period label for a date string or timestamp. */
    public function periodOf(string $date): string
    {
        return $this->periodStart(CarbonImmutable::parse($date, 'UTC'))->toDateString();
    }

    /** @return array{from: string, to: string, interval: string} */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'interval' => $this->interval];
    }

    private function periodStart(CarbonImmutable $day): CarbonImmutable
    {
        return match ($this->interval) {
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $day->startOfMonth(),
            default => $day->startOfDay(),
        };
    }

    private function next(CarbonImmutable $day): CarbonImmutable
    {
        return match ($this->interval) {
            'week' => $day->addWeek(),
            'month' => $day->addMonthNoOverflow(),
            default => $day->addDay(),
        };
    }
}
