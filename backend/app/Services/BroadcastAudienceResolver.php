<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns a broadcast audience into a user query. Only students and owners can be targeted (never staff), and at
 * least one narrowing criterion (roles, user_ids or university_id) is required, so "everyone" is impossible.
 */
class BroadcastAudienceResolver
{
    public const TARGETABLE_ROLES = ['landlord', 'tenant'];

    /** @param array<string, mixed> $audience
     * @return Builder<User>
     */
    public function query(array $audience): Builder
    {
        $roles = array_values(array_intersect((array) ($audience['roles'] ?? []), self::TARGETABLE_ROLES)) ?: self::TARGETABLE_ROLES;
        $status = $audience['status'] ?? UserStatus::Active->value;

        return User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->where('status', $status)
            ->when(! empty($audience['user_ids']), fn ($q) => $q->whereIn('id', array_map('intval', (array) $audience['user_ids'])))
            ->when(! empty($audience['university_id']), fn ($q) => $q->whereHas('studentProfile', fn ($p) => $p->where('university_id', (int) $audience['university_id'])))
            ->orderBy('id');
    }

    /** @param array<string, mixed> $audience */
    public static function hasCriterion(array $audience): bool
    {
        return ! empty($audience['roles']) || ! empty($audience['user_ids']) || ! empty($audience['university_id']);
    }
}
