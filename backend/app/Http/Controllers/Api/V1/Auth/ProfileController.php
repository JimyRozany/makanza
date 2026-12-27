<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Notifications\IdentityVerificationRequiredNotification;
use App\Services\UserAccountService;
use App\Support\AdvertiserGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    /**
     * Get current authenticated user profile.
     */
    public function show(Request $request): JsonResponse
    {
        return (new UserResource($request->user()->load(['landlordProfile', 'studentProfile.university', 'studentProfile.faculty'])))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Update current authenticated user profile.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->fill($validated)->save();

        return (new UserResource($user->load(['landlordProfile', 'studentProfile.university', 'studentProfile.faculty'])))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Stage R D105: enable "advertise a property" on the current account (adds the landlord role).
     */
    public function enableAdvertiser(Request $request, UserAccountService $accounts): JsonResponse
    {
        $user = $request->user();
        $granted = $accounts->enableAdvertising($user);
        $user->refresh()->load(['landlordProfile', 'studentProfile.university', 'studentProfile.faculty']);

        if ($granted && ! AdvertiserGate::isVerified($user)) {
            $user->notify(new IdentityVerificationRequiredNotification);
        }

        return (new UserResource($user))->response()->setStatusCode($granted ? 201 : 200);
    }

    /**
     * Update current authenticated user password.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        return response()->json([
            'data' => [
                'message' => 'Password updated successfully.',
            ],
        ]);
    }
}
