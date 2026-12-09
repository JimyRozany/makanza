<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\BookingStatus;
use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * `GET /admin/dashboard` (7.1). Live aggregates with a short cache (D53). The revenue block needs
 * `dashboard.financial`; recent activity (latest audit log entries) needs `audit_logs.view` (owner decision D77).
 */
class DashboardController extends Controller
{
    /** Seconds the aggregates are cached (D53: live queries + short cache). */
    public const CACHE_SECONDS = 60;

    public const RECENT_ACTIVITY_LIMIT = 10;

    public function __invoke(Request $request, RentableAvailability $availability, SettingsRegistry $settings): JsonResponse
    {
        $data = Cache::remember('admin.dashboard.counts', self::CACHE_SECONDS, fn (): array => $this->counts($availability));

        if ($request->user()->can('dashboard.financial')) {
            $data += Cache::remember('admin.dashboard.revenue', self::CACHE_SECONDS, fn (): array => $this->revenue($settings));
        }

        if ($request->user()->can('audit_logs.view')) {
            $data['recent_activity'] = $this->recentActivity();
        }

        return response()->json(['data' => $data]);
    }

    /**
     * @return array<string, mixed>
     */
    private function counts(RentableAvailability $availability): array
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

        return [
            'users' => [
                'students' => User::role('tenant')->count(),
                'owners' => User::role('landlord')->count(),
            ],
            'properties' => [
                'total' => array_sum($propertyApproval),
                'by_approval' => $propertyApproval,
                'by_display_status' => $this->propertiesByDisplayStatus(),
            ],
            'rentables' => $rentables,
            'bookings' => $bookingStatuses,
            'listings' => [
                'published' => RentalListing::query()->where('status', 'published')->count(),
                'pending_review' => RentalListing::query()->where('status', 'pending_review')->count(),
            ],
        ];
    }

    /**
     * Counts by the derived `Property::display_status` (archived → inactive, then pending/rejected approval,
     * then available while a place is free, else rented), without loading every property.
     *
     * @return array{available: int, rented: int, pending: int, rejected: int, inactive: int}
     */
    private function propertiesByDisplayStatus(): array
    {
        $live = fn () => Property::query()->where('status', '!=', RecordStatus::Archived->value);
        $approved = $live()->where('approval_status', PropertyApprovalStatus::Approved->value)->count();
        $available = $live()->where('approval_status', PropertyApprovalStatus::Approved->value)->withFreePlace()->count();

        return [
            'available' => $available,
            'rented' => $approved - $available,
            'pending' => $live()->where('approval_status', PropertyApprovalStatus::Pending->value)->count(),
            'rejected' => $live()->where('approval_status', PropertyApprovalStatus::Rejected->value)->count(),
            'inactive' => Property::query()->where('status', RecordStatus::Archived->value)->count(),
        ];
    }

    /**
     * Collected commissions per currency (D35: never summed across currencies).
     *
     * @return array{revenue: array{by_currency: mixed}, warnings: list<string>}
     */
    private function revenue(SettingsRegistry $settings): array
    {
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
            ])->values()->all();

        return ['revenue' => ['by_currency' => $revenue], 'warnings' => $configured ? [] : ['commission_settings_unset']];
    }

    /**
     * Latest audit log entries, without request metadata or changed values (those stay on `GET /admin/audit-logs`).
     *
     * @return list<array<string, mixed>>
     */
    private function recentActivity(): array
    {
        return AuditLog::query()->with('actor:id,name')
            ->orderByDesc('id')
            ->limit(self::RECENT_ACTIVITY_LIMIT)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor ? ['id' => $log->actor->id, 'name' => $log->actor->name] : null,
                'auditable_type' => $log->auditable_type,
                'auditable_id' => $log->auditable_id,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all();
    }
}
