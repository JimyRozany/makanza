<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Exceptions\ApiException;
use App\Models\Refund;
use App\Models\RentPayment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RefundService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private Notifier $notifier,
    ) {}

    /** @param array<string, mixed> $data */
    public function request(RentPayment $payment, User $student, array $data): Refund
    {
        return DB::transaction(function () use ($payment, $student, $data): Refund {
            $locked = RentPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ((int) $locked->student_id !== $student->id) {
                throw new ApiException('not_found', 'The payment was not found.', 404);
            }
            if (! $locked->collected_via_platform) {
                throw new ApiException('refund_not_allowed', 'Only platform-collected payments can be refunded.', 422);
            }
            if ($locked->status->value !== 'paid') {
                throw new ApiException('refund_not_allowed', 'Only a paid payment can be refunded.', 422);
            }

            $amountMinor = Money::toMinor($data['amount']);
            if ($amountMinor <= 0) {
                throw new ApiException('invalid_amount', 'The refund amount must be positive.', 422);
            }

            $refundedMinor = $this->nonRejectedMinor($locked);
            $paymentMinor = Money::toMinor($locked->amount);
            if ($refundedMinor + $amountMinor > $paymentMinor) {
                throw new ApiException('refund_exceeds_payment', 'The refund exceeds the remaining payment amount.', 422);
            }

            $refund = (new Refund)->forceFill([
                'rent_payment_id' => $locked->id,
                'requested_by' => $student->id,
                'amount' => Money::fromMinor($amountMinor),
                'currency_code' => $locked->currency_code,
                'reason' => $data['reason'],
                'status' => RefundStatus::Requested,
            ]);
            $refund->save();

            $this->historyRecorder->record($refund, null, RefundStatus::Requested->value, $student->id, null, 'refund');
            $this->auditLogger->record('refund.requested', $refund, null, [
                'rent_payment_id' => $locked->id,
                'amount' => (string) $refund->amount,
            ], $student);

            return $refund->refresh();
        });
    }

    public function approve(Refund $refund, User $actor, ?string $note = null): Refund
    {
        return $this->decide($refund, $actor, RefundStatus::Approved, $note);
    }

    public function reject(Refund $refund, User $actor, string $note): Refund
    {
        return $this->decide($refund, $actor, RefundStatus::Rejected, $note);
    }

    public function process(Refund $refund, User $actor, ?string $reference = null): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $reference): Refund {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::Approved) {
                throw new ApiException('invalid_transition', 'Only an approved refund can be processed.', 422);
            }

            $locked->forceFill([
                'status' => RefundStatus::Processed,
                'processed_by' => $actor->id,
                'processed_at' => now(),
                'processing_reference' => $reference,
            ])->save();
            $this->historyRecorder->record($locked, RefundStatus::Approved->value, RefundStatus::Processed->value, $actor->id, $reference, 'refund');
            $this->auditLogger->record('refund.processed', $locked, ['status' => 'approved'], ['status' => 'processed'], $actor);
            $this->notifier->send(
                User::query()->find($locked->requested_by),
                'refund.processed',
                'Refund processed',
                'Your refund was recorded as handed back.',
                ['refund_id' => $locked->id],
            );

            return $locked->refresh();
        });
    }

    private function decide(Refund $refund, User $actor, RefundStatus $status, ?string $note): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $status, $note): Refund {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::Requested) {
                throw new ApiException('invalid_transition', 'Only a requested refund can be decided.', 422);
            }

            $locked->forceFill([
                'status' => $status,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();
            $this->historyRecorder->record($locked, RefundStatus::Requested->value, $status->value, $actor->id, $note, 'refund');
            $this->auditLogger->record('refund.'.$status->value, $locked, ['status' => 'requested'], ['status' => $status->value, 'note' => $note], $actor);
            $this->notifier->send(
                User::query()->find($locked->requested_by),
                'refund.'.$status->value,
                $status === RefundStatus::Approved ? 'Refund approved' : 'Refund rejected',
                'A refund request was '.$status->value.'.',
                ['refund_id' => $locked->id],
            );

            return $locked->refresh();
        });
    }

    private function nonRejectedMinor(RentPayment $payment): int
    {
        return (int) Refund::query()
            ->where('rent_payment_id', $payment->id)
            ->whereIn('status', [RefundStatus::Requested, RefundStatus::Approved, RefundStatus::Processed])
            ->get(['amount'])
            ->sum(fn (Refund $refund): int => Money::toMinor($refund->amount));
    }
}
