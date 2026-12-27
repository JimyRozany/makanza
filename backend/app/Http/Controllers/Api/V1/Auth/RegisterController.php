<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\LandlordVerificationStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\LandlordProfile;
use App\Models\ReferralCode;
use App\Models\User;
use App\Notifications\IdentityVerificationRequiredNotification;
use App\Services\ReferralService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    /**
     * Handle user registration.
     */
    public function __construct(private ReferralService $referrals) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'locale' => $validated['locale'] ?? 'en',
                'status' => UserStatus::Active,
            ]);

            $user->assignRole($validated['role']);

            if (! empty($validated['referral_code'])) {
                $code = ReferralCode::query()->where('code', mb_strtoupper(trim($validated['referral_code'])))->where('is_active', true)->first();
                if ($code !== null) {
                    $this->referrals->attach($user, $code);
                }
            }

            if ($validated['role'] === 'landlord') {
                LandlordProfile::create([
                    'user_id' => $user->id,
                    'display_name' => $user->name,
                    'contact_email' => $user->email,
                    'contact_phone' => $user->phone,
                    'verification_status' => LandlordVerificationStatus::Unverified,
                ]);
            }

            return $user;
        });

        event(new Registered($user));

        // Stage R D106: a new advertiser is told (in-app + email) that identity verification is required.
        if ($validated['role'] === 'landlord') {
            $user->notify(new IdentityVerificationRequiredNotification);
        }

        // Authenticate the user for SPA cookie session
        Auth::login($user);

        return (new UserResource($user->load('landlordProfile')))
            ->response()
            ->setStatusCode(201);
    }
}
