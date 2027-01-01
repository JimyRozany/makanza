<?php

namespace App\Http\Resources;

use App\Models\VerificationRequest;
use App\Support\IdentityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->getRoleNames()->values()->all();
        $primaryRole = $roles[0] ?? null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $primaryRole,
            'roles' => $roles,
            'permissions' => $this->getAllPermissions()->pluck('name')->values()->all(),
            'email_verified' => $this->hasVerifiedEmail(),
            'phone' => $this->phone,
            'locale' => $this->locale ?? 'en',
            'avatar_path' => $this->avatar_path,
            'status' => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'landlord_profile' => $this->whenLoaded('landlordProfile', function () {
                return $this->landlordProfile ? [
                    'display_name' => $this->landlordProfile->display_name,
                    'bio' => $this->landlordProfile->bio,
                    'contact_phone' => $this->landlordProfile->contact_phone,
                    'contact_email' => $this->landlordProfile->contact_email,
                    'verification_status' => $this->landlordProfile->verification_status instanceof \BackedEnum
                        ? $this->landlordProfile->verification_status->value
                        : $this->landlordProfile->verification_status,
                ] : null;
            }),
            // Stage R D106: drives the site-wide verification banner (profile status + latest identity request).
            'advertiser_verification' => $this->whenLoaded('landlordProfile', fn () => $this->landlordProfile ? $this->advertiserVerification() : null),
            // D116: the signed-in user's own identity status (seekers need it to contact owners); not sent for other users.
            'identity_verification' => $this->when($request->user()?->id === $this->id, fn () => $this->identityVerification()),
            'student_profile' => $this->when($this->hasRole('tenant') && $this->relationLoaded('studentProfile'), fn () => $this->studentProfile
                ? (new StudentProfileResource($this->studentProfile))->resolve($request)
                : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array{status: string, verified: bool, latest_request: array{id: int, status: string, review_note: string|null, created_at: string|null}|null} */
    private function identityVerification(): array
    {
        $status = IdentityVerification::status($this->resource);
        $latest = IdentityVerification::latestRequest($this->resource);
        $latestStatus = $latest?->status;

        return [
            'status' => $status,
            'verified' => $status === 'verified',
            'latest_request' => $latest === null ? null : [
                'id' => $latest->id,
                'status' => $latestStatus instanceof \BackedEnum ? $latestStatus->value : (string) $latestStatus,
                'review_note' => $latest->review_note,
                'created_at' => $latest->created_at?->toIso8601String(),
            ],
        ];
    }

    /** @return array{status: string, verified: bool, latest_request: array{id: int, status: string, review_note: string|null, created_at: string|null}|null} */
    private function advertiserVerification(): array
    {
        $status = $this->landlordProfile->verification_status;
        $status = $status instanceof \BackedEnum ? $status->value : (string) $status;
        $latest = VerificationRequest::query()
            ->where('subject_type', 'user')->where('subject_id', $this->id)->where('type', 'owner_identity')
            ->latest('id')->first(['id', 'status', 'review_note', 'created_at']);
        $latestStatus = $latest?->status;

        return [
            'status' => $status,
            'verified' => $status === 'verified',
            'latest_request' => $latest === null ? null : [
                'id' => $latest->id,
                'status' => $latestStatus instanceof \BackedEnum ? $latestStatus->value : (string) $latestStatus,
                'review_note' => $latest->review_note,
                'created_at' => $latest->created_at?->toIso8601String(),
            ],
        ];
    }
}
