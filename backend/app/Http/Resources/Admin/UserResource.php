<?php

namespace App\Http\Resources\Admin;

use App\Models\StatusHistory;
use App\Models\User;
use App\Support\IdentityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student or owner as staff see it (7.2). Phone, contact phone and student number appear only with
 * `users.view_sensitive`; the status history only on the detail endpoint.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $sensitive = (bool) $request->user()?->can('users.view_sensitive');
        $student = $this->relationLoaded('studentProfile') ? $this->studentProfile : null;
        $landlord = $this->relationLoaded('landlordProfile') ? $this->landlordProfile : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->hasRole('landlord') ? 'landlord' : 'tenant',
            'status' => $this->status->value,
            'email_verified' => $this->hasVerifiedEmail(),
            'locale' => $this->locale ?? 'en',
            'phone' => $this->when($sensitive, $this->phone),
            'student_profile' => $this->when($student !== null, fn (): array => [
                'university' => $student->university ? ['id' => $student->university->id, 'name' => $student->university->localizedName()] : null,
                'faculty' => $student->faculty ? ['id' => $student->faculty->id, 'name' => $student->faculty->localizedName()] : null,
                'year_of_study' => $student->year_of_study,
                'student_number' => $this->when($sensitive, $student->student_number),
                'verification_status' => $student->verification_status->value,
                'verified_at' => $student->verified_at?->toIso8601String(),
            ]),
            'landlord_profile' => $this->when($landlord !== null, fn (): array => [
                'display_name' => $landlord->display_name,
                'contact_email' => $landlord->contact_email,
                'contact_phone' => $this->when($sensitive, $landlord->contact_phone),
                'verification_status' => $landlord->verification_status instanceof \BackedEnum ? $landlord->verification_status->value : $landlord->verification_status,
            ]),
            // D116: identity (national ID) status, so staff can find seekers waiting for review.
            'identity_verification' => $this->when($this->relationLoaded('latestIdentityRequest'), fn (): array => [
                'status' => $status = IdentityVerification::status($this->resource),
                'verified' => $status === 'verified',
            ]),
            'status_history' => $this->when($this->relationLoaded('statusHistories'), fn () => $this->statusHistories->map(fn (StatusHistory $history): array => [
                'from' => $history->from_status,
                'to' => $history->to_status,
                'note' => $history->note,
                'actor' => $history->actor ? ['id' => $history->actor->id, 'name' => $history->actor->name] : null,
                'at' => $history->created_at?->toIso8601String(),
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
