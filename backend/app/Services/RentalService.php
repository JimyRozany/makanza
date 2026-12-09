<?php

namespace App\Services;

use App\Enums\RentalStatus;
use App\Exceptions\ApiException;
use App\Models\Rental;
use App\Models\RentPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RentalService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private Notifier $notifier,
        private ReferralService $referrals,
    ) {}

    public function activate(Rental $rental, ?User $actor = null, bool $system = false): Rental
    {
        return DB::transaction(function () use ($rental, $actor, $system): Rental {
            $locked = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ($locked->status !== RentalStatus::Upcoming) {
                throw new ApiException('invalid_transition', 'Only an upcoming rental can be activated.', 422);
            }

            $locked->forceFill(['status' => RentalStatus::Active, 'activated_at' => now()])->save();
            $this->historyRecorder->record($locked, RentalStatus::Upcoming->value, RentalStatus::Active->value, $actor?->id, 'Rental start date reached.', 'rental', $system);
            $this->notifier->send($locked->student, 'rental.started', 'Rental started', 'Your rental is now active.', ['rental_id' => $locked->id]);
            $this->referrals->onRentalEvent($locked, 'rental_started');

            return $locked->refresh();
        });
    }

    public function end(Rental $rental, ?User $actor = null, bool $system = false): Rental
    {
        return DB::transaction(function () use ($rental, $actor, $system): Rental {
            $locked = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ($locked->status !== RentalStatus::Active) {
                throw new ApiException('invalid_transition', 'Only an active rental can be ended.', 422);
            }

            $locked->forceFill(['status' => RentalStatus::Ended, 'ended_at' => now()])->save();
            $this->historyRecorder->record($locked, RentalStatus::Active->value, RentalStatus::Ended->value, $actor?->id, $system ? 'Rental end date reached.' : 'Rental ended early.', 'rental', $system);
            $this->auditLogger->record('rental.ended', $locked, ['status' => 'active'], ['status' => 'ended'], $actor);
            $this->notifier->send($locked->student, 'rental.ended', 'Rental ended', 'Your rental has ended.', ['rental_id' => $locked->id]);

            return $locked->refresh();
        });
    }

    public function cancel(Rental $rental, ?User $actor, string $reasonCode, ?string $note = null, bool $system = false): Rental
    {
        return DB::transaction(function () use ($rental, $actor, $reasonCode, $note, $system): Rental {
            $locked = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if (! $locked->status->isNonTerminal()) {
                throw new ApiException('invalid_transition', 'The rental status transition is not allowed.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => RentalStatus::Cancelled,
                'cancelled_by' => $actor?->id,
                'cancelled_at' => now(),
                'cancellation_reason_code' => $reasonCode,
                'cancellation_note' => $note,
            ])->save();

            $payments = RentPayment::query()
                ->where('rental_id', $locked->id)
                ->whereIn('status', ['due', 'pending_confirmation'])
                ->whereDate('due_date', '>=', today())
                ->lockForUpdate()
                ->get();

            foreach ($payments as $payment) {
                $paymentFrom = $payment->status->value;
                $payment->forceFill(['status' => 'cancelled'])->save();
                $this->historyRecorder->record($payment, $paymentFrom, 'cancelled', $actor?->id, 'The rental was cancelled.', 'rent_payment', $system);
            }

            $this->historyRecorder->record($locked, $from->value, RentalStatus::Cancelled->value, $actor?->id, $note, 'rental', $system);
            $this->auditLogger->record('rental.cancelled', $locked, ['status' => $from->value], ['status' => 'cancelled', 'reason_code' => $reasonCode], $actor);
            $this->notifier->send($locked->student, 'rental.cancelled', 'Rental cancelled', 'A rental was cancelled.', ['rental_id' => $locked->id]);
            $this->notifier->send($locked->owner, 'rental.cancelled', 'Rental cancelled', 'A rental was cancelled.', ['rental_id' => $locked->id]);

            return $locked->refresh();
        });
    }

    public function activateDueRentals(): int
    {
        return $this->transitionDue(RentalStatus::Upcoming, fn (Rental $rental) => $this->activate($rental, null, true), fn ($query) => $query->whereDate('start_date', '<=', today()));
    }

    public function endDueRentals(): int
    {
        return $this->transitionDue(RentalStatus::Active, fn (Rental $rental) => $this->end($rental, null, true), fn ($query) => $query->whereDate('end_date', '<=', today()));
    }

    /** @param callable(Rental): Rental $action */
    private function transitionDue(RentalStatus $from, callable $action, callable $constraint): int
    {
        $count = 0;
        Rental::query()->where('status', $from)->tap($constraint)->orderBy('id')->chunkById(100, function ($rentals) use (&$count, $action): void {
            foreach ($rentals as $rental) {
                $action($rental);
                $count++;
            }
        });

        return $count;
    }
}
