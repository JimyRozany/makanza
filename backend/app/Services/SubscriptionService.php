<?php

namespace App\Services;

use App\Enums\RentalListingStatus;
use App\Enums\SubscriptionRequestKind;
use App\Enums\SubscriptionRequestStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\RentalListing;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InvalidImageException;
use App\Support\Money;
use App\Support\SettingsRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Subscriptions (Stage R D90, D92, D98). Payment happens outside MAKANZA; an admin activates a request.
 *  - kind is derived on the server: no open subscription → new; same plan → renewal; higher price while active →
 *    upgrade (prorated difference, end date unchanged); lower price while active → downgrade (applies at the end
 *    date). In grace, a different plan starts a new cycle.
 *  - a cycle is 30 days; renewal extends from the later of the end date and the approval time
 *  - expiry: 30 days → grace (`subscription.grace_days`) → ended (Free). The listings above the new limit are paused
 *    (`plan_paused_at`), keeping the advertiser's chosen listing, then the most recently published; they come back
 *    on the next approval within the new limit.
 * Coupons (D91, R8) are applied by CouponService when the request is created and released on reject/cancel.
 * Lock order: request → user → subscription (→ coupon); listing changes run after that transaction.
 */
class SubscriptionService
{
    public const CYCLE_DAYS = 30;

    public function __construct(
        private PlanResolver $plans,
        private ListingQuota $quota,
        private ListingWorkflowService $listings,
        private SettingsRegistry $settings,
        private AuditLogger $audit,
        private Notifier $notifier,
        private ImageProcessor $images,
        private ListingPriority $priority,
        private CouponService $coupons,
    ) {}

    /** @return array{kind: SubscriptionRequestKind, amount: string} */
    public function quote(User $user, Plan $plan): array
    {
        $current = $this->plans->current($user);
        if ($current === null) {
            return ['kind' => SubscriptionRequestKind::New, 'amount' => (string) $plan->price_amount];
        }
        if ($current->plan_id === $plan->id) {
            return ['kind' => SubscriptionRequestKind::Renewal, 'amount' => (string) $plan->price_amount];
        }
        if ($current->status === SubscriptionStatus::Grace) {
            return ['kind' => SubscriptionRequestKind::New, 'amount' => (string) $plan->price_amount];
        }
        $diff = Money::toMinor((string) $plan->price_amount) - Money::toMinor((string) $current->plan->price_amount);
        if ($diff <= 0) {
            return ['kind' => SubscriptionRequestKind::Downgrade, 'amount' => (string) $plan->price_amount];
        }

        return ['kind' => SubscriptionRequestKind::Upgrade, 'amount' => $this->prorate($diff, $this->remainingDays($current), $plan->currency_code)];
    }

    /**
     * The quote plus the coupon discount (Stage R D91): an explicit code, else the advertiser's running coupon.
     *
     * @return array{kind: SubscriptionRequestKind, amount: string, gross: string, coupon: array{coupon: Coupon, month: int, discount: string, amount: string}|null}
     */
    public function price(User $user, Plan $plan, ?string $couponCode = null, bool $lock = false): array
    {
        $quote = $this->quote($user, $plan);
        $coupon = $this->coupons->preview($user, $plan, $quote['kind'], $quote['amount'], $couponCode, $lock);

        return ['kind' => $quote['kind'], 'amount' => $coupon['amount'] ?? $quote['amount'], 'gross' => $quote['amount'], 'coupon' => $coupon];
    }

    /** @param array{plan_id: int, payment_method: string, payment_reference: string, coupon_code?: string|null} $data */
    public function createRequest(User $user, array $data, UploadedFile $receipt): SubscriptionRequest
    {
        $file = $this->storeReceipt($user, $receipt);

        try {
            return DB::transaction(function () use ($user, $data, $file): SubscriptionRequest {
                User::query()->whereKey($user->id)->lockForUpdate()->first();
                if (SubscriptionRequest::query()->where('user_id', $user->id)->where('status', SubscriptionRequestStatus::Pending->value)->exists()) {
                    throw new ApiException('subscription_request_pending', 'You already have a subscription request waiting for review.', 409);
                }
                $plan = Plan::query()->active()->findOrFail($data['plan_id']);
                $quote = $this->price($user, $plan, $data['coupon_code'] ?? null, lock: true);

                $request = new SubscriptionRequest(['payment_method' => $data['payment_method'], 'payment_reference' => $data['payment_reference']]);
                $request->forceFill([
                    'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => $quote['kind'], 'amount' => $quote['amount'],
                    'currency_code' => $plan->currency_code, 'status' => SubscriptionRequestStatus::Pending,
                    'coupon_id' => $quote['coupon']['coupon']->id ?? null, 'discount_amount' => $quote['coupon']['discount'] ?? '0',
                ] + $file)->save();
                $this->audit->recordCreated('subscription_request.created', $request, $user);
                if ($quote['coupon'] !== null) {
                    $this->coupons->redeem($request, $quote['coupon'], $user);
                }

                return $request->refresh();
            });
        } catch (\Throwable $exception) {
            Storage::disk($file['disk'])->delete($file['path']);
            throw $exception;
        }
    }

    public function cancel(SubscriptionRequest $request, User $user): SubscriptionRequest
    {
        return DB::transaction(function () use ($request, $user): SubscriptionRequest {
            $locked = $this->lockPending($request);
            $this->coupons->release($locked);
            $locked->forceFill(['status' => SubscriptionRequestStatus::Cancelled])->save();
            $this->audit->record('subscription_request.cancelled', $locked, ['status' => 'pending'], ['status' => 'cancelled'], $user);

            return $locked->refresh();
        });
    }

    public function reject(SubscriptionRequest $request, User $admin, string $reason): SubscriptionRequest
    {
        $rejected = DB::transaction(function () use ($request, $admin, $reason): SubscriptionRequest {
            $locked = $this->lockPending($request);
            $this->coupons->release($locked);
            $locked->forceFill(['status' => SubscriptionRequestStatus::Rejected, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => $reason])->save();
            $this->audit->record('subscription_request.rejected', $locked, ['status' => 'pending'], ['status' => 'rejected', 'reason' => $reason], $admin);

            return $locked->refresh();
        });
        $this->notifier->send($rejected->user, 'subscription.request_rejected', 'Subscription request not approved', "Your request for the {$rejected->plan->name_en} plan was not approved: {$reason}", ['subscription_request_id' => $rejected->id]);

        return $rejected;
    }

    public function approve(SubscriptionRequest $request, User $admin): SubscriptionRequest
    {
        [$approved, $subscription] = DB::transaction(function () use ($request, $admin): array {
            $locked = $this->lockPending($request);
            $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            $current = Subscription::query()->open()->where('user_id', $user->id)->lockForUpdate()->first();
            $plan = Plan::query()->findOrFail($locked->plan_id);

            $subscription = match ($locked->kind) {
                SubscriptionRequestKind::New => $this->startNew($user, $plan, $locked, $current),
                SubscriptionRequestKind::Renewal => $current !== null && $current->plan_id === $plan->id
                    ? $this->extend($current, $locked)
                    : $this->startNew($user, $plan, $locked, $current),
                SubscriptionRequestKind::Upgrade => $this->upgrade($current, $plan, $locked),
                SubscriptionRequestKind::Downgrade => $this->scheduleDowngrade($user, $current, $plan, $locked),
            };

            $locked->forceFill([
                'status' => SubscriptionRequestStatus::Approved, 'reviewed_by' => $admin->id, 'reviewed_at' => now(),
                'subscription_id' => $subscription->id,
            ])->save();
            $this->audit->record('subscription_request.approved', $locked, ['status' => 'pending'], ['status' => 'approved', 'subscription_id' => $subscription->id], $admin);

            return [$locked->refresh(), $subscription->refresh()];
        });

        $this->priority->syncOwner($approved->user);
        if ($subscription->status === SubscriptionStatus::Active && $subscription->plan_id === $approved->plan_id) {
            $this->listings->clearExpiryFor($approved->user, $this->quota->expiresAt($approved->user));
            $this->listings->restorePlanPaused($approved->user, $admin);
        }
        $this->notifier->send($approved->user, 'subscription.request_approved', 'Subscription activated', "Your {$approved->plan->name_en} plan request was approved.", [
            'subscription_request_id' => $approved->id, 'subscription_id' => $subscription->id,
        ]);

        return $approved;
    }

    /** The listing that stays published when the plan ends (D98). */
    public function keepListing(User $user, int $listingId): Subscription
    {
        return DB::transaction(function () use ($user, $listingId): Subscription {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $current = Subscription::query()->open()->where('user_id', $user->id)->lockForUpdate()->first();
            if ($current === null) {
                throw new ApiException('invalid_transition', 'You have no paid subscription to end.', 422);
            }
            $listing = RentalListing::query()->where('created_by', $user->id)->find($listingId);
            if ($listing === null || $listing->status !== RentalListingStatus::Published) {
                throw new ApiException('validation_failed', 'Pick one of your published listings.', 422, ['listing_id' => ['Pick one of your published listings.']]);
            }
            $old = $current->keep_listing_id;
            $current->forceFill(['keep_listing_id' => $listing->id])->save();
            $this->audit->record('subscription.keep_listing', $current, ['keep_listing_id' => $old], ['keep_listing_id' => $listing->id], $user);

            return $current->refresh();
        });
    }

    /** Reminder `subscription.reminder_days` before the end date (D92), once per cycle. */
    public function remind(): int
    {
        $days = (int) ($this->settings->value('subscription.reminder_days') ?? 3);
        $count = 0;
        Subscription::query()->where('status', SubscriptionStatus::Active->value)->whereNull('reminded_at')->whereNull('next_plan_id')
            ->where('ends_at', '<=', now()->addDays($days))->where('ends_at', '>', now())
            ->with(['user', 'plan'])->chunkById(100, function ($rows) use (&$count): void {
                foreach ($rows as $subscription) {
                    $updated = Subscription::query()->whereKey($subscription->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);
                    if ($updated === 1) {
                        $this->notifier->send($subscription->user, 'subscription.expiring', 'Your plan ends soon', "Your {$subscription->plan->name_en} plan ends on {$subscription->ends_at->toDateString()}. Send a renewal request to keep your listings.", ['subscription_id' => $subscription->id]);
                        $count++;
                    }
                }
            });

        return $count;
    }

    /**
     * Scheduled (D98): a cycle that reached its end date starts the scheduled downgrade or enters grace; a grace
     * that ran out ends the subscription (Free) and pauses the listings above the Free limit.
     *
     * @return array{downgraded: int, grace: int, ended: int}
     */
    public function expire(): array
    {
        $result = ['downgraded' => 0, 'grace' => 0, 'ended' => 0];
        $graceDays = (int) ($this->settings->value('subscription.grace_days') ?? 3);

        foreach (Subscription::query()->where('status', SubscriptionStatus::Active->value)->where('ends_at', '<=', now())->pluck('id') as $id) {
            $changed = DB::transaction(function () use ($id, $graceDays): ?Subscription {
                $locked = Subscription::query()->whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->status !== SubscriptionStatus::Active || $locked->ends_at->isFuture()) {
                    return null;
                }
                if ($locked->next_plan_id !== null) {
                    $old = ['plan_id' => $locked->plan_id];
                    $locked->forceFill([
                        'plan_id' => $locked->next_plan_id, 'next_plan_id' => null, 'starts_at' => $locked->ends_at,
                        'ends_at' => $locked->ends_at->copy()->addDays(self::CYCLE_DAYS), 'reminded_at' => null,
                    ])->save();
                    $this->audit->record('subscription.downgraded', $locked, $old, ['plan_id' => $locked->plan_id]);

                    return $locked;
                }
                $locked->forceFill(['status' => SubscriptionStatus::Grace, 'grace_ends_at' => $locked->ends_at->copy()->addDays($graceDays)])->save();
                $this->audit->record('subscription.grace', $locked, ['status' => 'active'], ['status' => 'grace']);

                return $locked;
            });
            if ($changed === null) {
                continue;
            }
            $changed->load(['user', 'plan']);
            if ($changed->status === SubscriptionStatus::Active) {
                $this->applyLimit($changed->user, $changed->plan->listings_limit, $changed->keep_listing_id);
                $this->priority->syncOwner($changed->user);
                $result['downgraded']++;
            } else {
                $this->notifier->send($changed->user, 'subscription.grace', 'Your plan has ended', "Your {$changed->plan->name_en} plan ended. Your listings stay visible until {$changed->grace_ends_at->toDateString()}; renew before then to keep them all.", ['subscription_id' => $changed->id]);
                $result['grace']++;
            }
        }

        foreach (Subscription::query()->where('status', SubscriptionStatus::Grace->value)->where('grace_ends_at', '<=', now())->pluck('id') as $id) {
            $ended = DB::transaction(function () use ($id): ?Subscription {
                $locked = Subscription::query()->whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->status !== SubscriptionStatus::Grace || $locked->grace_ends_at->isFuture()) {
                    return null;
                }
                $locked->forceFill(['status' => SubscriptionStatus::Ended, 'ended_at' => now()])->save();
                $this->audit->record('subscription.ended', $locked, ['status' => 'grace'], ['status' => 'ended']);

                return $locked;
            });
            if ($ended === null) {
                continue;
            }
            $ended->load('user');
            $free = $this->plans->defaultPlan();
            $kept = $this->applyLimit($ended->user, $free?->listings_limit, $ended->keep_listing_id);
            $this->listings->startExpiryFor($kept, $this->quota->expiresAt($ended->user));
            $this->priority->syncOwner($ended->user);
            $this->notifier->send($ended->user, 'subscription.ended', 'You are on the Free plan', 'Your paid plan ended. Listings above the Free plan limit were paused; they come back when you subscribe again.', ['subscription_id' => $ended->id]);
            $result['ended']++;
        }

        return $result;
    }

    /**
     * Keeps up to `$limit` published listings (the chosen one first, then the most recently published) and pauses
     * the others with `plan_paused_at`. Returns the ids that stay published.
     *
     * @return list<int>
     */
    private function applyLimit(User $user, ?int $limit, ?int $keepListingId): array
    {
        $published = RentalListing::query()->where('created_by', $user->id)->where('status', RentalListingStatus::Published->value)
            ->orderByDesc('published_at')->orderByDesc('id')->pluck('id')->all();
        if ($keepListingId !== null && in_array($keepListingId, $published, true)) {
            $published = array_values(array_unique([$keepListingId, ...$published]));
        }
        if ($limit === null) {
            return $published;
        }
        $keep = array_slice($published, 0, $limit);
        foreach (array_slice($published, $limit) as $id) {
            $this->listings->pauseForPlan(RentalListing::query()->findOrFail($id));
        }

        return $keep;
    }

    private function startNew(User $user, Plan $plan, SubscriptionRequest $request, ?Subscription $current): Subscription
    {
        if ($current !== null && $current->status === SubscriptionStatus::Active) {
            throw new ApiException('invalid_transition', 'The advertiser already has an active plan; reject this request and ask for a new one.', 422);
        }
        if ($current !== null) {
            $current->forceFill(['status' => SubscriptionStatus::Ended, 'ended_at' => now()])->save();
            $this->audit->record('subscription.ended', $current, ['status' => 'grace'], ['status' => 'ended']);
        }
        $subscription = new Subscription(['user_id' => $user->id, 'plan_id' => $plan->id, 'starts_at' => now(), 'ends_at' => now()->addDays(self::CYCLE_DAYS)]);
        $subscription->forceFill(['status' => SubscriptionStatus::Active, 'activated_by_request_id' => $request->id])->save();
        $this->audit->recordCreated('subscription.started', $subscription);

        return $subscription;
    }

    private function extend(Subscription $current, SubscriptionRequest $request): Subscription
    {
        $from = $current->ends_at->isFuture() ? $current->ends_at->copy() : now();
        $old = ['status' => $current->status->value, 'ends_at' => $current->ends_at->toIso8601String()];
        $current->forceFill([
            'status' => SubscriptionStatus::Active, 'ends_at' => $from->addDays(self::CYCLE_DAYS), 'grace_ends_at' => null,
            'reminded_at' => null, 'next_plan_id' => null, 'activated_by_request_id' => $request->id,
        ])->save();
        $this->audit->record('subscription.renewed', $current, $old, ['status' => 'active', 'ends_at' => $current->ends_at->toIso8601String()]);

        return $current;
    }

    private function upgrade(?Subscription $current, Plan $plan, SubscriptionRequest $request): Subscription
    {
        if ($current === null || $current->status !== SubscriptionStatus::Active) {
            throw new ApiException('invalid_transition', 'The plan this upgrade was priced for is no longer active; reject this request and ask for a new one.', 422);
        }
        $old = ['plan_id' => $current->plan_id];
        $current->forceFill(['plan_id' => $plan->id, 'next_plan_id' => null, 'activated_by_request_id' => $request->id])->save();
        $this->audit->record('subscription.upgraded', $current, $old, ['plan_id' => $plan->id]);

        return $current;
    }

    private function scheduleDowngrade(User $user, ?Subscription $current, Plan $plan, SubscriptionRequest $request): Subscription
    {
        if ($current === null || $current->status === SubscriptionStatus::Grace) {
            // The paid cycle is over: the lower plan starts now.
            return $this->startNew($user, $plan, $request, $current);
        }
        $current->forceFill(['next_plan_id' => $plan->id])->save();
        $this->audit->record('subscription.downgrade_scheduled', $current, ['next_plan_id' => null], ['next_plan_id' => $plan->id]);

        return $current;
    }

    private function lockPending(SubscriptionRequest $request): SubscriptionRequest
    {
        $locked = SubscriptionRequest::query()->lockForUpdate()->findOrFail($request->id);
        if ($locked->status !== SubscriptionRequestStatus::Pending) {
            throw new ApiException('invalid_transition', 'This request was already handled.', 422);
        }

        return $locked;
    }

    private function remainingDays(Subscription $current): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($current->ends_at, false) / 86400));
    }

    /** (difference) × days / 30, rounded half up to the currency's minor unit (D98). */
    private function prorate(int $diffMinor, int $days, string $currencyCode): string
    {
        $minorUnit = (int) (Currency::query()->whereKey($currencyCode)->value('minor_unit') ?? 2);
        $step = 10 ** max(0, 3 - $minorUnit);
        $raw = $diffMinor * min($days, self::CYCLE_DAYS) / self::CYCLE_DAYS;

        return Money::fromMinor((int) (round($raw / $step) * $step));
    }

    /** @return array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string} */
    private function storeReceipt(User $user, UploadedFile $file): array
    {
        $disk = (string) config('filesystems.private_disk', 'private');
        if (config('filesystems.disks.'.$disk.'.serve') !== false) {
            throw new ApiException('private_disk_misconfigured', 'The private disk is not configured safely.', 500);
        }
        $contents = (string) file_get_contents($file->getRealPath());
        $clientMime = (string) $file->getMimeType();
        if (in_array($clientMime, ['image/jpeg', 'image/png'], true)) {
            try {
                $processed = $this->images->process($contents);
            } catch (InvalidImageException $exception) {
                throw new ApiException('invalid_document', $exception->getMessage(), 422);
            }
            [$contents, $mime, $extension] = [$processed->bytes, $processed->mime, $processed->extension];
        } elseif ($clientMime === 'application/pdf' && str_starts_with(ltrim($contents), '%PDF-')) {
            [$mime, $extension] = ['application/pdf', 'pdf'];
        } else {
            throw new ApiException('invalid_document', 'Only PDF, JPEG and PNG files are allowed.', 422);
        }
        $path = 'subscription-receipts/'.$user->id.'/'.Str::uuid().'.'.$extension;
        Storage::disk($disk)->put($path, $contents);

        return [
            'disk' => $disk, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'mime_type' => $mime, 'size_bytes' => strlen($contents), 'sha256' => hash('sha256', $contents),
        ];
    }
}
