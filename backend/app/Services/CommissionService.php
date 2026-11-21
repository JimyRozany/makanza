<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Exceptions\ApiException;
use App\Models\Commission;
use App\Models\Rental;
use App\Models\User;
use App\Support\Money;
use App\Support\SettingsRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CommissionService
{
    public function __construct(
        private SettingsRegistry $settings,
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private RentPaymentScheduleService $schedule,
    ) {}

    /** @return list<Commission> */
    public function generateForRental(Rental $rental): array
    {
        $payerSetting = $this->settings->value('commission.payer');
        $type = $this->settings->value('commission.type');
        $dueTrigger = $this->settings->value('commission.due_trigger');

        if (! is_string($payerSetting) || ! is_string($type) || ! is_string($dueTrigger)) {
            return [];
        }

        $payers = $payerSetting === 'both' ? ['student', 'owner'] : [$payerSetting];
        $basisMinor = $this->schedule->totalRentMinor($rental);
        $dueDate = $this->dueDate($rental, $dueTrigger);
        $created = [];

        foreach ($payers as $payerType) {
            $value = $this->settings->value('commission.'.$payerType.'_value');
            if ($value === null) {
                continue;
            }

            $amountMinor = $type === 'percent'
                ? Money::percentOf($basisMinor, $value)
                : Money::toMinor($value);
            $payerId = $payerType === 'student' ? $rental->student_id : $rental->owner_id;

            $commission = Commission::query()->where(['rental_id' => $rental->id, 'payer_type' => $payerType])->first()
                ?? (new Commission)->forceFill(['rental_id' => $rental->id, 'payer_type' => $payerType] + [
                    'payer_id' => $payerId,
                    'amount' => Money::fromMinor($amountMinor),
                    'currency_code' => $rental->currency_code,
                    'status' => CommissionStatus::Due,
                    'due_date' => $dueDate->toDateString(),
                    'calculation' => [
                        'payer' => $payerType,
                        'type' => $type,
                        'configured_value' => (string) $value,
                        'basis_amount' => Money::fromMinor($basisMinor),
                        'due_trigger' => $dueTrigger,
                        'due_after_days' => (int) ($this->settings->value('commission.due_after_days') ?? 0),
                        'currency' => $rental->currency_code,
                        'rental_price' => (string) $rental->price_amount,
                        'rental_period' => $rental->rental_period,
                    ],
                ]);
            if (! $commission->exists) {
                $commission->save();
                $commission->wasRecentlyCreated = true;
            }

            if ($commission->wasRecentlyCreated) {
                $this->historyRecorder->record($commission, null, CommissionStatus::Due->value, null, 'Generated with the rental.', 'commission', true);
                $created[] = $commission;
            }
        }

        return $created;
    }

    public function collect(Commission $commission, User $actor, ?string $note = null): Commission
    {
        return DB::transaction(function () use ($commission, $actor, $note): Commission {
            $locked = Commission::query()->lockForUpdate()->findOrFail($commission->id);
            $this->assertDue($locked);

            $locked->forceFill([
                'status' => CommissionStatus::Collected,
                'collected_at' => now(),
                'collected_by' => $actor->id,
                'collection_note' => $note,
            ])->save();
            $this->historyRecorder->record($locked, CommissionStatus::Due->value, CommissionStatus::Collected->value, $actor->id, $note, 'commission');
            $this->auditLogger->record('commission.collected', $locked, ['status' => 'due'], ['status' => 'collected'], $actor);

            return $locked->refresh();
        });
    }

    public function waive(Commission $commission, User $actor, string $reason): Commission
    {
        return DB::transaction(function () use ($commission, $actor, $reason): Commission {
            $locked = Commission::query()->lockForUpdate()->findOrFail($commission->id);
            $this->assertDue($locked);

            $locked->forceFill([
                'status' => CommissionStatus::Waived,
                'waived_at' => now(),
                'waived_by' => $actor->id,
                'waive_reason' => $reason,
            ])->save();
            $this->historyRecorder->record($locked, CommissionStatus::Due->value, CommissionStatus::Waived->value, $actor->id, $reason, 'commission');
            $this->auditLogger->record('commission.waived', $locked, ['status' => 'due'], ['status' => 'waived', 'reason' => $reason], $actor);

            return $locked->refresh();
        });
    }

    /** @param array{amount: string, note?: string|null} $data */
    public function correctAmount(Commission $commission, User $actor, array $data): Commission
    {
        return DB::transaction(function () use ($commission, $actor, $data): Commission {
            $locked = Commission::query()->lockForUpdate()->findOrFail($commission->id);
            $this->assertDue($locked);

            $oldAmount = (string) $locked->amount;
            $locked->amount = Money::fromMinor(Money::toMinor($data['amount']));
            $locked->save();

            $calculation = $locked->calculation;
            $calculation['corrections'] = [...($calculation['corrections'] ?? []), [
                'from' => $oldAmount,
                'to' => (string) $locked->amount,
                'note' => $data['note'] ?? null,
                'by' => $actor->id,
                'at' => now()->toIso8601String(),
            ]];
            $locked->calculation = $calculation;
            $locked->save();

            $this->auditLogger->record('commission.corrected', $locked, ['amount' => $oldAmount], ['amount' => (string) $locked->amount, 'note' => $data['note'] ?? null], $actor);

            return $locked->refresh();
        });
    }

    private function assertDue(Commission $commission): void
    {
        if ($commission->status !== CommissionStatus::Due) {
            throw new ApiException('invalid_transition', 'The commission status transition is not allowed.', 422);
        }
    }

    private function dueDate(Rental $rental, string $trigger): CarbonImmutable
    {
        $date = match ($trigger) {
            'rental_started' => CarbonImmutable::parse($rental->start_date),
            'rental_ended' => CarbonImmutable::parse($rental->end_date),
            default => CarbonImmutable::parse($rental->created_at ?? now()),
        };

        return $date->addDays((int) ($this->settings->value('commission.due_after_days') ?? 0));
    }
}
