<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\AlertSubscription;
use App\Models\User;
use App\Support\SystemAlerts;
use InvalidArgumentException;

/** Raises a system alert to active staff holding `alerts.receive` who have not unsubscribed (default: subscribed). */
class SystemAlertService
{
    public function __construct(private Notifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function raise(string $key, string $title, string $body, array $data = []): int
    {
        if (! array_key_exists($key, SystemAlerts::KEYS)) {
            throw new InvalidArgumentException("Unknown system alert key [$key].");
        }

        $optedOut = AlertSubscription::query()->where(['alert_key' => $key, 'is_enabled' => false])->pluck('user_id');
        $recipients = User::query()->permission('alerts.receive')
            ->where('status', UserStatus::Active)->whereNotIn('id', $optedOut)->get();

        $recipients->each(fn (User $u) => $this->notifier->send($u, 'system_alert.'.$key, $title, $body, $data));

        return $recipients->count();
    }

    /** @return array<string, bool> key => enabled for the user */
    public function subscriptionsFor(User $user): array
    {
        $rows = AlertSubscription::query()->where('user_id', $user->id)->pluck('is_enabled', 'alert_key');

        return collect(SystemAlerts::KEYS)->map(fn ($label, $key) => (bool) ($rows[$key] ?? true))->all();
    }
}
