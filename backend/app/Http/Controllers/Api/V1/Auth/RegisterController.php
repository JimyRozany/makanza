<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\LandlordVerificationStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\LandlordProfile;
use App\Models\User;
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

        // Authenticate the user for SPA cookie session
        Auth::login($user);

        return (new UserResource($user->load('landlordProfile')))
            ->response()
            ->setStatusCode(201);
    }
}
