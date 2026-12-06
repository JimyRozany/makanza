<?php

namespace App\Services;

use App\Contracts\PushSender;
use App\Exceptions\ApiException;
use App\Models\DeviceToken;
use App\Models\NotificationBroadcast;
use App\Models\NotificationDelivery;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Support\NotificationPlaceholders;
use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class NotificationBroadcastService
{
    /** Channels that are actually delivered; `email` is recorded as `skipped` until a provider exists (Q11). */
    private const DELIVERED_CHANNELS = ['database', 'push'];

    public function __construct(
        private BroadcastAudienceResolver $audiences,
        private AuditLogger $audit,
        private PushSender $push,
        private SettingsRegistry $settings,
    ) {}

    /** @param array<string, mixed> $data validated request data */
    public function create(User $actor, array $data): NotificationBroadcast
    {
        $audience = $data['audience'];
        $count = $this->guardRecipients($audience);

        $scheduled = ! empty($data['scheduled_at']);
        $broadcast = DB::transaction(function () use ($actor, $data, $count, $scheduled): NotificationBroadcast {
            $broadcast = new NotificationBroadcast([
                'title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience'],
                'channels' => array_values(array_unique($data['channels'])), 'scheduled_at' => $data['scheduled_at'] ?? null,
            ]);
            $broadcast->forceFill([
                'created_by' => $actor->id, 'template_id' => $data['template_id'] ?? null,
                'status' => $scheduled ? 'scheduled' : 'queued', 'recipients_count' => $count,
            ])->save();
            $this->audit->recordCreated('notification_broadcast.created', $broadcast, $actor);

            return $broadcast;
        });

        return $broadcast;
    }

    public function cancel(NotificationBroadcast $broadcast, User $actor): NotificationBroadcast
    {
        return DB::transaction(function () use ($broadcast, $actor): NotificationBroadcast {
            $locked = NotificationBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            if (! in_array($locked->status, NotificationBroadcast::CANCELLABLE, true)) {
                throw new ApiException('invalid_transition', 'Only a draft, scheduled or queued broadcast can be cancelled.', 422);
            }
            $old = $locked->attributesToArray();
            $locked->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
            $this->audit->recordUpdated('notification_broadcast.cancelled', $locked, $old, $actor);

            return $locked;
        });
    }

    /** Sends a queued (or due scheduled) broadcast. Idempotent: deliveries are unique per (broadcast, user, channel). */
    public function send(int $broadcastId): void
    {
        $broadcast = DB::transaction(function () use ($broadcastId): ?NotificationBroadcast {
            $locked = NotificationBroadcast::query()->lockForUpdate()->find($broadcastId);
            if ($locked === null || ! in_array($locked->status, ['queued', 'scheduled'], true)) {
                return null;
            }
            if ($locked->scheduled_at !== null && $locked->scheduled_at->isFuture()) {
                return null;
            }
            $locked->forceFill(['status' => 'sending', 'started_at' => now(), 'error' => null])->save();

            return $locked;
        });
        if ($broadcast === null) {
            return;
        }

        try {
            $count = $this->guardRecipients($broadcast->audience);
            $template = $broadcast->template_id ? NotificationTemplate::query()->find($broadcast->template_id) : null;
            $this->audiences->query($broadcast->audience)->chunkById(200, function ($users) use ($broadcast, $template): void {
                foreach ($users as $user) {
                    foreach ($broadcast->channels as $channel) {
                        $this->deliver($broadcast, $template, $user, $channel);
                    }
                }
            });
            $broadcast->forceFill(['status' => 'sent', 'finished_at' => now(), 'recipients_count' => $count])->save();
        } catch (Throwable $e) {
            $broadcast->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => Str::limit($e->getMessage(), 480, '')])->save();
        }
    }

    /** Dispatches every scheduled broadcast that is due; returns how many were picked up. */
    public function dueScheduledIds(): array
    {
        return NotificationBroadcast::query()->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())->pluck('id')->all();
    }

    /** @param array<string, mixed> $audience */
    private function guardRecipients(array $audience): int
    {
        if (! BroadcastAudienceResolver::hasCriterion($audience)) {
            throw new ApiException('validation_failed', 'The audience needs roles, user_ids or university_id.', 422, [
                'audience' => ['Provide at least one of roles, user_ids or university_id.'],
            ]);
        }
        $count = $this->audiences->query($audience)->count();
        if ($count === 0) {
            throw new ApiException('validation_failed', 'The audience matches no recipients.', 422, ['audience' => ['No recipients match.']]);
        }
        if ($count > (int) config('notifications.max_recipients')) {
            throw new ApiException('too_many_recipients', 'The audience exceeds the maximum number of recipients.', 422, [
                'audience' => ['Narrow the audience (maximum '.config('notifications.max_recipients').' recipients).'],
            ]);
        }

        return $count;
    }

    private function deliver(NotificationBroadcast $broadcast, ?NotificationTemplate $template, User $user, string $channel): void
    {
        $delivery = NotificationDelivery::query()->firstOrCreate(
            ['notification_broadcast_id' => $broadcast->id, 'user_id' => $user->id, 'channel' => $channel],
        );
        if (in_array($delivery->status, ['sent', 'skipped'], true)) {
            return;
        }
        if (! in_array($channel, self::DELIVERED_CHANNELS, true)) {
            $delivery->forceFill(['status' => 'skipped', 'error' => 'channel_not_configured'])->save();

            return;
        }

        try {
            [$title, $body] = $this->content($broadcast, $template, $user);
            if ($channel === 'push') {
                $this->deliverPush($delivery, $user, $title, $body, $broadcast);

                return;
            }
            $notification = new PlatformNotification('broadcast', $title, $body, ['broadcast_id' => $broadcast->id]);
            $notification->id = (string) Str::uuid();
            $user->notify($notification);
            $delivery->forceFill(['status' => 'sent', 'notification_id' => $notification->id, 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            $delivery->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250, '')])->save();
        }
    }

    private function deliverPush(NotificationDelivery $delivery, User $user, string $title, string $body, NotificationBroadcast $broadcast): void
    {
        if ($this->settings->value('notification.push_enabled') !== true) {
            $delivery->forceFill(['status' => 'skipped', 'error' => 'push_disabled'])->save();

            return;
        }
        $devices = DeviceToken::query()->where('user_id', $user->id)->active()->get();
        if ($devices->isEmpty()) {
            $delivery->forceFill(['status' => 'skipped', 'error' => 'no_device'])->save();

            return;
        }

        $accepted = 0;
        foreach ($devices as $device) {
            if ($this->push->send($device, $title, $body, ['broadcast_id' => $broadcast->id])) {
                $accepted++;
                $device->forceFill(['last_used_at' => now()])->save();
            }
        }
        $delivery->forceFill($accepted > 0
            ? ['status' => 'sent', 'sent_at' => now(), 'error' => null]
            : ['status' => 'failed', 'error' => 'push_rejected'])->save();
    }

    /** @return array{0: string, 1: string} */
    private function content(NotificationBroadcast $broadcast, ?NotificationTemplate $template, User $user): array
    {
        $vars = ['name' => (string) $user->name, 'platform_name' => (string) config('app.name')];
        $localized = $template === null ? null : NotificationTemplate::query()
            ->where(['key' => $template->key, 'channel' => 'database', 'is_active' => true])
            ->whereIn('locale', array_unique([(string) $user->locale, 'en']))
            ->orderByRaw('locale = ? DESC', [(string) $user->locale])->first();

        $title = $localized?->subject ?: $broadcast->title;
        $body = $localized?->body ?: $broadcast->body;

        return [NotificationPlaceholders::render($title, $vars), NotificationPlaceholders::render($body, $vars)];
    }
}
