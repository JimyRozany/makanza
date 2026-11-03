<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\IssueTokenRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TokenController extends Controller
{
    /**
     * Issue a personal access token for external clients (e.g. mobile app).
     */
    public function __invoke(IssueTokenRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        if ($user->status !== UserStatus::Active) {
            throw new ApiException(
                'account_suspended',
                'Your account has been suspended or deactivated. Please contact support.',
                403
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken($validated['device_name'])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => new UserResource($user->load('landlordProfile')),
            ],
        ]);
    }
}
