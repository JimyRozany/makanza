<?php

namespace App\Services\Analytics;

use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\LandlordProfile;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentPayment;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Services\RentableAvailability;
use App\Support\AnalyticsRange;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin analytics reports (7.4, #39). Each report mixes current totals ("now") with activity inside the
 * requested range; money is always grouped per currency (D35). `rows()` yields the raw export rows.
 */
class AnalyticsService
{
    /** Report-specific filters accepted on top of `from` / `to` (whitelist; anything else → 422). */
    public const FILTERS = [
        'users' => ['role'],
        'properties' => ['location_id'],
        'occupancy' => ['location_id'],
        'bookings' => ['property_id'],
        'financial' => ['currency'],
        'maintenance' => ['property_id'],
    ];

    public function __construct(private RentableAvailability $availability) {}

    /**
     * @param  array<string, mixed>  $filters  validated report filters (without from/to)
     * @return array<string, mixed>
     */
    public function report(string $report, AnalyticsRange $range, array $filters): array
    {
        return ['report' => $report, 'range' => $range->toArray(), 'filters' => (object) $filters] + match ($report) {
            'users' => $this->users($range, $filters),
            'properties' => $this->properties($range, $filters),
            'occupancy' => $this->occupancy($range, $filters),
            'bookings' => $this->bookings($range, $filters),
            'financial' => $this->financial($range, $filters),
            'maintenance' => $this->maintenance($range, $filters),
        };
    }

    /**
     * Validates report filters: only whitelisted keys, each with a type rule.
     *
     * @param  array<string, mixed>  $filter  raw `filter[...]` input including from/to
     * @return array<string, mixed>
     */
    public function filters(string $report, array $filter): array
    {
        $allowed = self::FILTERS[$report];
        $unknown = array_diff(array_keys($filter), ['from', 'to', ...$allowed]);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['filter' => [__('Unknown filter: :name.', ['name' => implode(', ', $unknown)])]]);
        }
        $rules = [
            'role' => ['nullable', 'in:tenant,landlord'],
            'location_id' => ['nullable', 'integer'],
            'property_id' => ['nullable', 'integer'],
            'currency' => ['nullable', 'string', 'size:3'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
        validator($filter, array_intersect_key($rules, array_flip(['from', 'to', ...$allowed])))->validate();

        return array_filter(array_intersect_key($filter, array_flip($allowed)), fn ($value): bool => $value !== null && $value !== '');
    }

    /** @return array<string, mixed> */
    private function users(AnalyticsRange $range, array $filters): array
    {
        $roles = isset($filters['role']) ? [$filters['role']] : ['tenant', 'landlord'];
        $byStatus = [];
        $series = $this->emptySeries($range, $roles);
        foreach ($roles as $role) {
            $byStatus[$role] = User::role($role)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')
                ->pluck('total', 'status')->map(fn ($n): int => (int) $n)->all();
            foreach ($this->dailyCounts(User::role($role), 'created_at', $range) as $day => $n) {
                $series[$range->periodOf($day)][$role] += $n;
            }
        }

        return [
            'totals' => array_map(fn (array $statuses): int => array_sum($statuses), $byStatus),
            'by_status' => $byStatus,
            'new_in_range' => array_combine($roles, array_map(fn (string $role): int => array_sum(array_column($series, $role)), $roles)),
            'verification' => [
                'students' => in_array('tenant', $roles, true) ? $this->countBy(StudentProfile::query(), 'verification_status') : null,
                'owners' => in_array('landlord', $roles, true) ? $this->countBy(LandlordProfile::query(), 'verification_status') : null,
            ],
            'series' => array_values($series),
        ];
    }

    /** @return array<string, mixed> */
    private function properties(AnalyticsRange $range, array $filters): array
    {
        $base = fn (): Builder => Property::query()->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id));
        $live = fn (): Builder => $base()->where('status', '!=', RecordStatus::Archived->value);
        $approved = $live()->where('approval_status', PropertyApprovalStatus::Approved->value)->count();
        $available = $live()->where('approval_status', PropertyApprovalStatus::Approved->value)->withFreePlace()->count();
        $series = $this->emptySeries($range, ['created']);
        foreach ($this->dailyCounts($base(), 'created_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['created'] += $n;
        }
        $byLocation = $base()->join('locations', 'locations.id', '=', 'properties.location_id')
            ->select('properties.location_id', 'locations.name', DB::raw('COUNT(*) as total'))
            ->groupBy('properties.location_id', 'locations.name')->orderByDesc('total')->limit(10)->get()
            ->map(fn ($row): array => ['location_id' => (int) $row->location_id, 'name' => $row->name, 'count' => (int) $row->total])->all();

        return [
            'totals' => [
                'all' => $base()->count(),
                'featured' => $live()->where('is_featured', true)->count(),
            ],
            'by_display_status' => [
                'available' => $available,
                'rented' => $approved - $available,
                'pending' => $live()->where('approval_status', PropertyApprovalStatus::Pending->value)->count(),
                'rejected' => $live()->where('approval_status', PropertyApprovalStatus::Rejected->value)->count(),
                'inactive' => $base()->where('status', RecordStatus::Archived->value)->count(),
            ],
            'reviewed_in_range' => $this->countBy($base()->whereBetween('approval_reviewed_at', $range->bounds()), 'approval_status'),
            'new_in_range' => array_sum(array_column($series, 'created')),
            'by_location' => $byLocation,
            'series' => array_values($series),
        ];
    }

    /** @return array<string, mixed> */
    private function occupancy(AnalyticsRange $range, array $filters): array
    {
        $byType = array_fill_keys(['unit', 'room', 'bed'], ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0]);
        $byProperty = [];
        foreach ($this->occupancyByProperty($filters) as $row) {
            $byProperty[] = $row;
            foreach (['total', 'available', 'reserved', 'occupied'] as $key) {
                $byType[$row['rentable_type']][$key] += $row[$key];
            }
        }
        $total = array_sum(array_column($byType, 'total'));
        $occupied = array_sum(array_column($byType, 'occupied'));
        $series = $this->emptySeries($range, ['started', 'ended']);
        $rentals = fn (): Builder => Rental::query()->when($filters['location_id'] ?? null, fn ($q, $id) => $q->whereHas('property', fn ($p) => $p->where('location_id', $id)));
        foreach ($this->dailyCounts($rentals()->whereNotNull('activated_at'), 'activated_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['started'] += $n;
        }
        foreach ($this->dailyCounts($rentals()->whereNotNull('ended_at'), 'ended_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['ended'] += $n;
        }
        usort($byProperty, fn (array $a, array $b): int => [$a['rate'], $a['property_id']] <=> [$b['rate'], $b['property_id']]);

        return [
            'totals' => ['places' => $total, 'occupied' => $occupied, 'rate' => $total > 0 ? round($occupied / $total, 4) : null],
            'by_rentable_type' => $byType,
            'by_property' => array_slice($byProperty, 0, 100),
            'series' => array_values($series),
        ];
    }

    /** @return array<string, mixed> */
    private function bookings(AnalyticsRange $range, array $filters): array
    {
        $inProperty = fn (Builder $q): Builder => $q->when($filters['property_id'] ?? null, fn ($b, $id) => $b->whereHas('listing.unit', fn ($u) => $u->where('property_id', $id)));
        $created = fn (): Builder => $inProperty(Booking::query())->whereBetween('created_at', $range->bounds());
        $byStatus = $this->countBy($created(), 'status');
        $series = $this->emptySeries($range, ['created']);
        foreach ($this->dailyCounts($inProperty(Booking::query()), 'created_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['created'] += $n;
        }
        // Rows answered "before" they were created (imported/seeded data) would skew the average, so they are skipped.
        $responded = $created()->whereNotNull('responded_at')->get(['created_at', 'responded_at'])
            ->filter(fn (Booking $b): bool => $b->responded_at->greaterThanOrEqualTo($b->created_at));
        $total = array_sum($byStatus);

        return [
            'totals' => ['created' => $total, 'completed' => $byStatus['completed'] ?? 0],
            'by_status' => $byStatus,
            'conversion_rate' => $total > 0 ? round(($byStatus['completed'] ?? 0) / $total, 4) : null,
            'avg_response_hours' => $responded->isEmpty() ? null
                : round($responded->avg(fn (Booking $b): float => $b->created_at->diffInMinutes($b->responded_at) / 60), 1),
            'viewings_by_status' => $this->countBy($inProperty(ViewingAppointment::query())->whereBetween('starts_at', $range->bounds()), 'status'),
            'series' => array_values($series),
        ];
    }

    /** @return array<string, mixed> */
    private function financial(AnalyticsRange $range, array $filters): array
    {
        $currency = fn (Builder $q): Builder => $q->when($filters['currency'] ?? null, fn ($b, $c) => $b->where('currency_code', strtoupper($c)));
        $byCurrency = [];
        $add = function (string $code, string $group, string $key, string $amount) use (&$byCurrency): void {
            $byCurrency[$code] ??= [
                'currency' => $code,
                'rent' => ['paid' => '0.000', 'outstanding' => '0.000', 'overdue' => '0.000'],
                'commissions' => ['collected' => '0.000', 'due' => '0.000', 'waived' => '0.000'],
                'refunds' => ['requested' => '0.000', 'processed' => '0.000'],
            ];
            $byCurrency[$code][$group][$key] = self::addMoney($byCurrency[$code][$group][$key], $amount);
        };
        $rent = $currency(RentPayment::query())->whereDate('due_date', '>=', $range->from->toDateString())->whereDate('due_date', '<=', $range->to->toDateString())
            ->select('currency_code', 'status', DB::raw('SUM(amount) as amount'))->groupBy('currency_code', 'status')->get();
        foreach ($rent as $row) {
            $key = match ($row->status->value) {
                'paid' => 'paid',
                'due', 'pending_confirmation' => 'outstanding',
                'overdue' => 'overdue',
                default => null,
            };
            if ($key !== null) {
                $add($row->currency_code, 'rent', $key, (string) $row->amount);
            }
        }
        $sumBy = fn (Builder $q, string $date): array => $currency($q)->whereBetween($date, $range->bounds())
            ->select('currency_code', DB::raw('SUM(amount) as amount'))->groupBy('currency_code')->pluck('amount', 'currency_code')->all();
        foreach ($sumBy(Commission::query()->where('status', 'collected'), 'collected_at') as $code => $amount) {
            $add($code, 'commissions', 'collected', (string) $amount);
        }
        foreach ($sumBy(Commission::query()->where('status', 'waived'), 'waived_at') as $code => $amount) {
            $add($code, 'commissions', 'waived', (string) $amount);
        }
        foreach ($sumBy(Commission::query()->where('status', 'due'), 'created_at') as $code => $amount) {
            $add($code, 'commissions', 'due', (string) $amount);
        }
        foreach ($sumBy(Refund::query(), 'created_at') as $code => $amount) {
            $add($code, 'refunds', 'requested', (string) $amount);
        }
        foreach ($sumBy(Refund::query()->where('status', 'processed'), 'processed_at') as $code => $amount) {
            $add($code, 'refunds', 'processed', (string) $amount);
        }

        $series = [];
        $bucket = function (string $date, string $code, string $key, string $amount) use (&$series, $range): void {
            $period = $range->periodOf($date);
            $series["{$period}|{$code}"] ??= ['period' => $period, 'currency' => $code, 'rent_paid' => '0.000', 'commission_collected' => '0.000'];
            $series["{$period}|{$code}"][$key] = self::addMoney($series["{$period}|{$code}"][$key], $amount);
        };
        $currency(RentPayment::query())->where('status', 'paid')->whereBetween('paid_at', $range->bounds())
            ->select(DB::raw('DATE(paid_at) as day'), 'currency_code', DB::raw('SUM(amount) as amount'))->groupBy('day', 'currency_code')->get()
            ->each(fn ($row) => $bucket($row->day, $row->currency_code, 'rent_paid', (string) $row->amount));
        $currency(Commission::query())->where('status', 'collected')->whereBetween('collected_at', $range->bounds())
            ->select(DB::raw('DATE(collected_at) as day'), 'currency_code', DB::raw('SUM(amount) as amount'))->groupBy('day', 'currency_code')->get()
            ->each(fn ($row) => $bucket($row->day, $row->currency_code, 'commission_collected', (string) $row->amount));
        ksort($series);
        ksort($byCurrency);

        return ['by_currency' => array_values($byCurrency), 'series' => array_values($series)];
    }

    /** @return array<string, mixed> */
    private function maintenance(AnalyticsRange $range, array $filters): array
    {
        $base = fn (): Builder => MaintenanceRequest::query()->when($filters['property_id'] ?? null, fn ($q, $id) => $q->where('property_id', $id));
        $created = fn (): Builder => $base()->whereBetween('created_at', $range->bounds());
        $series = $this->emptySeries($range, ['created', 'resolved']);
        foreach ($this->dailyCounts($base(), 'created_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['created'] += $n;
        }
        foreach ($this->dailyCounts($base()->whereNotNull('resolved_at'), 'resolved_at', $range) as $day => $n) {
            $series[$range->periodOf($day)]['resolved'] += $n;
        }
        $resolved = $base()->whereBetween('resolved_at', $range->bounds())->get(['created_at', 'resolved_at'])
            ->filter(fn (MaintenanceRequest $m): bool => $m->resolved_at->greaterThanOrEqualTo($m->created_at));

        return [
            'totals' => [
                'created' => $created()->count(),
                'open_now' => $base()->whereIn('status', ['pending', 'in_progress'])->count(),
            ],
            'by_status' => $this->countBy($created(), 'status'),
            'by_category' => $this->countBy($created(), 'category'),
            'avg_resolution_hours' => $resolved->isEmpty() ? null
                : round($resolved->avg(fn (MaintenanceRequest $m): float => $m->created_at->diffInMinutes($m->resolved_at) / 60), 1),
            'series' => array_values($series),
        ];
    }

    /**
     * Raw rows for CSV/XLSX exports: a header row, then one row per record (records created in the range,
     * occupancy = one row per property now). Streams in chunks.
     *
     * @return Generator<int, list<scalar|null>>
     */
    public function rows(string $report, AnalyticsRange $range, array $filters): Generator
    {
        $date = fn ($value): ?string => $value?->toIso8601String();
        switch ($report) {
            case 'users':
                yield ['id', 'name', 'email', 'role', 'status', 'created_at'];
                $query = User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', isset($filters['role']) ? [$filters['role']] : ['tenant', 'landlord']))
                    ->with('roles:id,name')->whereBetween('created_at', $range->bounds());
                foreach ($query->lazyById(500) as $user) {
                    yield [$user->id, $user->name, $user->email, $user->roles->pluck('name')->first(), $user->status->value, $date($user->created_at)];
                }
                break;
            case 'properties':
                yield ['id', 'title', 'landlord_id', 'location', 'status', 'approval_status', 'is_featured', 'created_at'];
                $query = Property::query()->with('location:id,name')->whereBetween('created_at', $range->bounds())
                    ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id));
                foreach ($query->lazyById(500) as $p) {
                    yield [$p->id, $p->title, $p->landlord_id, $p->location?->name, $p->status->value, $p->approval_status->value, $p->is_featured ? 'yes' : 'no', $date($p->created_at)];
                }
                break;
            case 'occupancy':
                yield ['property_id', 'title', 'rentable_type', 'total', 'available', 'reserved', 'occupied', 'rate'];
                foreach ($this->occupancyByProperty($filters) as $row) {
                    yield [$row['property_id'], $row['title'], $row['rentable_type'], $row['total'], $row['available'], $row['reserved'], $row['occupied'], $row['rate']];
                }
                break;
            case 'bookings':
                yield ['id', 'status', 'listing_id', 'tenant_id', 'desired_move_in', 'responded_at', 'created_at'];
                $query = Booking::query()->whereBetween('created_at', $range->bounds())
                    ->when($filters['property_id'] ?? null, fn ($q, $id) => $q->whereHas('listing.unit', fn ($u) => $u->where('property_id', $id)));
                foreach ($query->lazyById(500) as $b) {
                    yield [$b->id, $b->status->value, $b->rental_listing_id, $b->tenant_id, $b->desired_move_in?->toDateString(), $date($b->responded_at), $date($b->created_at)];
                }
                break;
            case 'financial':
                yield ['record', 'id', 'rental_id', 'status', 'amount', 'currency', 'date'];
                $currency = fn (Builder $q): Builder => $q->when($filters['currency'] ?? null, fn ($b, $c) => $b->where('currency_code', strtoupper($c)));
                foreach ($currency(RentPayment::query())->whereDate('due_date', '>=', $range->from->toDateString())->whereDate('due_date', '<=', $range->to->toDateString())->lazyById(500) as $r) {
                    yield ['rent_payment', $r->id, $r->rental_id, $r->status->value, (string) $r->amount, $r->currency_code, $r->due_date?->toDateString()];
                }
                foreach ($currency(Commission::query())->whereBetween('created_at', $range->bounds())->lazyById(500) as $c) {
                    yield ['commission', $c->id, $c->rental_id, $c->status->value, (string) $c->amount, $c->currency_code, $c->due_date?->toDateString()];
                }
                foreach ($currency(Refund::query())->whereBetween('created_at', $range->bounds())->lazyById(500) as $f) {
                    yield ['refund', $f->id, null, $f->status->value, (string) $f->amount, $f->currency_code, $date($f->created_at)];
                }
                break;
            case 'maintenance':
                yield ['id', 'property_id', 'category', 'title', 'status', 'created_at', 'resolved_at'];
                $query = MaintenanceRequest::query()->whereBetween('created_at', $range->bounds())
                    ->when($filters['property_id'] ?? null, fn ($q, $id) => $q->where('property_id', $id));
                foreach ($query->lazyById(500) as $m) {
                    yield [$m->id, $m->property_id, $m->category, $m->title, $m->status->value, $date($m->created_at), $date($m->resolved_at)];
                }
                break;
        }
    }

    /**
     * Places per property now (unit, room or bed depending on each unit's rental mode).
     *
     * @return Generator<int, array{property_id: int, title: string, rentable_type: string, total: int, available: int, reserved: int, occupied: int, rate: float|null}>
     */
    private function occupancyByProperty(array $filters): Generator
    {
        $properties = Property::query()->where('status', '!=', RecordStatus::Archived->value)
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id));
        foreach ($properties->lazyById(200) as $property) {
            $sum = [];
            PropertyUnit::query()->where('property_id', $property->id)->each(function (PropertyUnit $unit) use (&$sum): void {
                $type = match ($unit->rental_mode?->value) {
                    'per_room' => 'room',
                    'per_bed' => 'bed',
                    default => 'unit',
                };
                $summary = $this->availability->unitSummary($unit);
                $sum[$type] ??= ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0];
                foreach (['total', 'available', 'reserved', 'occupied'] as $key) {
                    $sum[$type][$key] += $summary[$key];
                }
            });
            foreach ($sum as $type => $counts) {
                yield ['property_id' => $property->id, 'title' => $property->title, 'rentable_type' => $type] + $counts
                    + ['rate' => $counts['total'] > 0 ? round($counts['occupied'] / $counts['total'], 4) : null];
            }
        }
    }

    /** Exact sum of two DECIMAL(14,3) strings (no bcmath on every host): works in integer thousandths. */
    private static function addMoney(string $a, string $b): string
    {
        $thousandths = (int) round((float) $a * 1000) + (int) round((float) $b * 1000);
        $sign = $thousandths < 0 ? '-' : '';
        $abs = abs($thousandths);

        return $sign.intdiv($abs, 1000).'.'.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, array<string, int|string>>
     */
    private function emptySeries(AnalyticsRange $range, array $metrics): array
    {
        $out = [];
        foreach ($range->periods() as $period) {
            $out[$period] = ['period' => $period] + array_fill_keys($metrics, 0);
        }

        return $out;
    }

    /**
     * Rows per UTC day of `$column` inside the range (`DATE()` works on MySQL and SQLite).
     *
     * @return array<string, int>
     */
    private function dailyCounts(Builder $query, string $column, AnalyticsRange $range): array
    {
        $qualified = $query->getModel()->qualifyColumn($column);

        return $query->whereBetween($qualified, $range->bounds())
            ->select(DB::raw("DATE($qualified) as day"), DB::raw('COUNT(*) as total'))
            ->groupBy('day')->pluck('total', 'day')->map(fn ($n): int => (int) $n)->all();
    }

    /** @return array<string, int> */
    private function countBy(Builder $query, string $column): array
    {
        return $query->select($column, DB::raw('COUNT(*) as total'))->groupBy($column)->get()
            ->mapWithKeys(fn ($row): array => [($row->{$column} instanceof \BackedEnum ? $row->{$column}->value : (string) $row->{$column}) => (int) $row->total])
            ->all();
    }
}
