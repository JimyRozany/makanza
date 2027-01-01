<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\LandlordVerificationStatus;
use App\Enums\RecordStatus;
use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\LandlordProfile;
use App\Models\Property;
use App\Models\Rental;
use App\Models\SupportCase;
use App\Models\User;
use App\Notifications\UserInvitedNotification;
use App\Support\IdentityVerification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Staff-created accounts and profile edits for students and owners (7.2-B).
 */
class UserAccountService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Creates a `pending` student or owner with an unusable random password and emails a set-password link.
     *
     * @param  array{name: string, email: string, role: string, phone?: string|null, locale?: string|null}  $data
     */
    public function invite(array $data, User $actor): User
    {
        $user = DB::transaction(function () use ($data, $actor): User {
            $user = User::withoutEvents(fn () => User::query()->forceCreate([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make(Str::random(64)),
                'phone' => $data['phone'] ?? null,
                'locale' => $data['locale'] ?? 'en',
                'status' => UserStatus::Pending,
            ]));
            $user->assignRole($data['role']);
            if ($data['role'] === 'landlord') {
                $this->ensureLandlordProfile($user);
            }
            $this->historyRecorder->record($user, null, UserStatus::Pending->value, $actor->id, 'invited');
            $this->auditLogger->record('user.invited', $user, null, ['role' => $data['role'], 'status' => UserStatus::Pending->value], $actor);

            return $user;
        });

        $user->notify(new UserInvitedNotification(Password::broker()->createToken($user)));

        return $user;
    }

    /**
     * True when a `pending` account was created by staff, so setting its password activates it
     * (a registration awaiting approval stays pending).
     */
    public function isInvited(User $user): bool
    {
        return AuditLog::query()->where('action', 'user.invited')
            ->where('auditable_type', $user->getMorphClass())->where('auditable_id', (string) $user->id)->exists();
    }

    /** Called after a successful password reset: an invited `pending` account becomes active with a verified email. */
    public function acceptInvitation(User $user): void
    {
        if ($user->status !== UserStatus::Pending || ! $this->isInvited($user)) {
            return;
        }
        DB::transaction(function () use ($user): void {
            User::withoutEvents(fn () => $user->forceFill([
                'status' => UserStatus::Active,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save());
            $this->historyRecorder->record($user, UserStatus::Pending->value, UserStatus::Active->value, $user->id, 'invitation accepted');
            $this->auditLogger->record('user.invitation_accepted', $user, ['status' => UserStatus::Pending->value], ['status' => UserStatus::Active->value], $user);
        });
    }

    /**
     * Profile edit by staff: name, phone, locale and role (tenant ⇄ landlord only, without active obligations).
     *
     * @param  array{name?: string, phone?: string|null, locale?: string|null, role?: string}  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $actor): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $currentRole = $locked->hasRole('landlord') ? 'landlord' : 'tenant';
            $old = ['name' => $locked->name, 'phone' => $locked->phone, 'locale' => $locked->locale, 'role' => $currentRole];

            $newRole = $data['role'] ?? $currentRole;
            if ($newRole !== $currentRole) {
                $obligations = $this->activeObligations($locked, true);
                if ($obligations !== []) {
                    throw new ApiException('user_has_active_obligations', 'The role cannot change while the account has active obligations.', 409, ['obligations' => $obligations]);
                }
                $locked->syncRoles([$newRole]);
                if ($newRole === 'landlord') {
                    $this->ensureLandlordProfile($locked);
                }
            }

            $locked->forceFill(array_intersect_key($data, array_flip(['name', 'phone', 'locale'])))->save();
            $new = ['name' => $locked->name, 'phone' => $locked->phone, 'locale' => $locked->locale, 'role' => $newRole];
            $changedKeys = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
            if ($changedKeys !== []) {
                $this->auditLogger->record('user.updated', $locked, array_intersect_key($old, array_flip($changedKeys)), array_intersect_key($new, array_flip($changedKeys)), $actor);
            }

            return $locked->refresh();
        });
    }

    /**
     * Soft-deletes a student or owner (D38): refused with 409 while obligations remain (owners also with
     * properties that are not archived); revokes tokens. Personal data is cleared later by `users:anonymize`.
     */
    public function delete(User $user, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $actor, $reason): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $obligations = $this->activeObligations($locked, $locked->hasRole('landlord'));
            if ($obligations !== []) {
                throw new ApiException('user_has_active_obligations', 'The account cannot be deleted while it has active obligations.', 409, ['obligations' => $obligations]);
            }

            if ($locked->tokens()->delete() > 0) {
                app(LoginHistoryRecorder::class)->record('token_revoked', $locked, 'sanctum');
            }
            $this->auditLogger->record('user.deleted', $locked, null, array_filter(['reason' => $reason]), $actor);
            $locked->delete();
        });
    }

    /**
     * Clears the personal data of one soft-deleted account (D38, retention job). Ids, financial and audit
     * rows stay; the email becomes a non-routable placeholder so the address can be registered again.
     */
    public function anonymize(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::withTrashed()->lockForUpdate()->findOrFail($user->id);
            if ($locked->anonymized_at !== null || $locked->deleted_at === null) {
                return;
            }

            $locked->forceFill([
                'name' => 'Deleted user',
                'email' => "deleted-user-{$locked->id}@anonymized.invalid",
                'phone' => null,
                'avatar_path' => null,
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'anonymized_at' => now(),
            ])->saveQuietly();
            LandlordProfile::query()->where('user_id', $locked->id)->update(['display_name' => 'Deleted owner', 'bio' => null, 'contact_phone' => null, 'contact_email' => null]);
            $locked->studentProfile()->update(['student_number' => null]);
            app(VerificationService::class)->purgeDocumentsOf($locked); // D78: documents go with the account's anonymization.
            $this->auditLogger->record('user.anonymized', $locked, null, null, null);
        });
    }

    /**
     * Non-terminal obligations (D38): open bookings, upcoming/active rentals (as student or owner), open
     * disputes; with `$asOwner`, also properties that are not archived.
     *
     * @return list<string>
     */
    public function activeObligations(User $user, bool $asOwner = false): array
    {
        $checks = [
            'bookings' => fn () => Booking::query()->where('tenant_id', $user->id)
                ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Accepted->value])->exists(),
            'rentals' => fn () => Rental::query()->where(fn ($query) => $query->where('student_id', $user->id)->orWhere('owner_id', $user->id))
                ->whereIn('status', ['upcoming', 'active'])->exists(),
            'disputes' => fn () => SupportCase::query()->where('type', 'dispute')
                ->where(fn ($query) => $query->where('opened_by', $user->id)->orWhere('against_user_id', $user->id))
                ->whereIn('status', ['open', 'in_progress'])->exists(),
        ];
        if ($asOwner) {
            $checks['properties'] = fn () => Property::query()->where('landlord_id', $user->id)
                ->where('status', '!=', RecordStatus::Archived->value)->exists();
        }

        return array_keys(array_filter(array_map(fn (callable $check): bool => $check(), $checks)));
    }

    /**
     * Stage R D105: a seeker enables "advertise a property" — the account gets the landlord role (keeping
     * tenant) and a landlord profile. Idempotent. Staff accounts cannot become advertisers this way.
     *
     * @return bool true when the role was newly granted
     */
    public function enableAdvertising(User $user): bool
    {
        $nonAccountRoles = $user->getRoleNames()->diff(['tenant', 'landlord']);
        if ($nonAccountRoles->isNotEmpty()) {
            throw new ApiException('forbidden', 'Staff accounts cannot advertise properties.', 403);
        }

        return DB::transaction(function () use ($user): bool {
            $granted = ! $user->hasRole('landlord');
            if ($granted) {
                $user->assignRole('landlord');
            }
            $this->ensureLandlordProfile($user);

            if ($granted) {
                $this->auditLogger->record('user.advertising_enabled', $user, null, ['roles' => $user->getRoleNames()->values()->all()], $user);
            }

            return $granted;
        });
    }

    private function ensureLandlordProfile(User $user): void
    {
        // D116: an identity already verified (or waiting) as a seeker carries over to the new advertiser profile.
        LandlordProfile::query()->firstOrCreate(['user_id' => $user->id], [
            'display_name' => $user->name,
            'contact_email' => $user->email,
            'contact_phone' => $user->phone,
            'verification_status' => LandlordVerificationStatus::from(IdentityVerification::status($user->unsetRelation('landlordProfile'))),
        ]);
    }
}
