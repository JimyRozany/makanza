<?php

namespace App\Services;

use App\Enums\RentPaymentStatus;
use App\Exceptions\ApiException;
use App\Models\RentPayment;
use App\Models\User;
use App\Support\Money;
use App\Support\SettingsRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RentPaymentService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private Notifier $notifier,
        private SettingsRegistry $settings,
    ) {}

    /** @param array<string, mixed> $data */
    public function reportPaid(RentPayment $payment, User $student, array $data): RentPayment
    {
        return DB::transaction(function () use ($payment, $student, $data): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($locked->status, [RentPaymentStatus::Due, RentPaymentStatus::Overdue], true)) {
                throw new ApiException('invalid_transition', 'This payment cannot be reported as paid.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => RentPaymentStatus::PendingConfirmation,
                'paid_at' => $data['paid_at'] ?? now(),
                'method' => $data['method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'reported_by' => $student->id,
                'reported_at' => now(),
            ])->save();
            $this->historyRecorder->record($locked, $from->value, RentPaymentStatus::PendingConfirmation->value, $student->id, null, 'rent_payment');
            $this->notifier->send($locked->owner, 'payment.reported', 'Payment reported', 'A student reported a rent payment.', ['rent_payment_id' => $locked->id, 'rental_id' => $locked->rental_id]);

            return $locked->refresh();
        });
    }

    public function confirm(RentPayment $payment, User $actor): RentPayment
    {
        return DB::transaction(function () use ($payment, $actor): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== RentPaymentStatus::PendingConfirmation) {
                throw new ApiException('invalid_transition', 'Only a reported payment can be confirmed.', 422);
            }

            $locked->forceFill([
                'status' => RentPaymentStatus::Paid,
                'paid_at' => $locked->paid_at ?? now(),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ])->save();
            $this->historyRecorder->record($locked, RentPaymentStatus::PendingConfirmation->value, RentPaymentStatus::Paid->value, $actor->id, null, 'rent_payment');
            $this->auditLogger->record('rent_payment.confirmed', $locked, ['status' => 'pending_confirmation'], ['status' => 'paid'], $actor);
            $this->notifier->send($locked->student, 'payment.confirmed', 'Payment confirmed', 'Your rent payment was confirmed.', ['rent_payment_id' => $locked->id]);

            return $locked->refresh();
        });
    }

    public function rejectReport(RentPayment $payment, User $actor, string $note): RentPayment
    {
        return DB::transaction(function () use ($payment, $actor, $note): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== RentPaymentStatus::PendingConfirmation) {
                throw new ApiException('invalid_transition', 'Only a reported payment can be rejected.', 422);
            }

            $locked->forceFill([
                'status' => RentPaymentStatus::Due,
                'paid_at' => null,
                'method' => null,
                'reference' => null,
                'reported_by' => null,
                'reported_at' => null,
                'note' => $note,
            ])->save();
            $this->historyRecorder->record($locked, RentPaymentStatus::PendingConfirmation->value, RentPaymentStatus::Due->value, $actor->id, $note, 'rent_payment');
            $this->notifier->send($locked->student, 'payment.report_rejected', 'Payment report rejected', 'The owner rejected the reported payment.', ['rent_payment_id' => $locked->id]);

            return $locked->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function recordByAdmin(RentPayment $payment, User $actor, array $data): RentPayment
    {
        return DB::transaction(function () use ($payment, $actor, $data): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($locked->status, [RentPaymentStatus::Due, RentPaymentStatus::Overdue, RentPaymentStatus::PendingConfirmation], true)) {
                throw new ApiException('invalid_transition', 'This payment cannot be recorded as paid.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => RentPaymentStatus::Paid,
                'paid_at' => $data['paid_at'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ])->save();
            $this->historyRecorder->record($locked, $from->value, RentPaymentStatus::Paid->value, $actor->id, $data['note'] ?? null, 'rent_payment');
            $this->auditLogger->record('rent_payment.recorded', $locked, ['status' => $from->value], ['status' => 'paid'], $actor);

            return $locked->refresh();
        });
    }

    public function markCollectedViaPlatform(RentPayment $payment, User $actor): RentPayment
    {
        return DB::transaction(function () use ($payment, $actor): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== RentPaymentStatus::Paid) {
                throw new ApiException('invalid_transition', 'Only a paid payment can be marked as platform-collected.', 422);
            }

            $locked->forceFill(['collected_via_platform' => true])->save();
            $this->auditLogger->record('rent_payment.platform_collected', $locked, ['collected_via_platform' => false], ['collected_via_platform' => true], $actor);

            return $locked->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateSchedule(RentPayment $payment, User $actor, array $data): RentPayment
    {
        return DB::transaction(function () use ($payment, $actor, $data): RentPayment {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== RentPaymentStatus::Due) {
                throw new ApiException('invalid_transition', 'Only a due payment can be adjusted.', 422);
            }

            $old = $locked->attributesToArray();
            if (array_key_exists('amount', $data)) {
                $minor = Money::toMinor($data['amount']);
                if ($minor <= 0) {
                    throw new ApiException('invalid_amount', 'The payment amount must be positive.', 422);
                }
                $locked->amount = Money::fromMinor($minor);
            }
            if (array_key_exists('due_date', $data)) {
                $locked->due_date = $data['due_date'];
            }
            if (array_key_exists('note', $data)) {
                $locked->note = $data['note'];
            }
            $locked->save();
            $this->auditLogger->recordUpdated('rent_payment.adjusted', $locked, $old, $actor);

            return $locked->refresh();
        });
    }

    public function markOverdue(): int
    {
        $grace = (int) ($this->settings->value('rental.overdue_grace_days') ?? 0);
        $cutoff = CarbonImmutable::today()->subDays($grace)->toDateString();
        $count = 0;

        RentPayment::query()
            ->where('status', RentPaymentStatus::Due)
            ->whereDate('due_date', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($payments) use (&$count): void {
                foreach ($payments as $payment) {
                    $locked = RentPayment::query()->lockForUpdate()->find($payment->id);
                    if ($locked === null || $locked->status !== RentPaymentStatus::Due) {
                        continue;
                    }
                    $locked->forceFill(['status' => RentPaymentStatus::Overdue, 'overdue_at' => now()])->save();
                    $this->historyRecorder->record($locked, RentPaymentStatus::Due->value, RentPaymentStatus::Overdue->value, null, 'Payment became overdue.', 'rent_payment', true);
                    $this->notifier->send($locked->student, 'payment.overdue', 'Payment overdue', 'A rent payment is overdue.', ['rent_payment_id' => $locked->id]);
                    $count++;
                }
            });

        return $count;
    }
}
