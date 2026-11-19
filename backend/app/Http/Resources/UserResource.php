<?php

namespace App\Http\Resources;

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
            'student_profile' => $this->when($this->hasRole('tenant') && $this->relationLoaded('studentProfile'), fn () => $this->studentProfile
                ? (new StudentProfileResource($this->studentProfile))->resolve($request)
                : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
