<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\IssueTokenRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\LoginHistoryRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TokenController extends Controller
{
    /**
     * Issue a personal access token for external clients (e.g. mobile app).
     */
    public function __invoke(IssueTokenRequest $request, LoginHistoryRecorder $history): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $history->record('failed', $user, 'sanctum', $validated['email']);

            throw ValidationException::withMessages([
                'email' => [__('Invalid credentials.')],
            ]);
        }

        if (in_array($user->status, [UserStatus::Suspended, UserStatus::Deactivated, UserStatus::Blocked], true)) {
            $history->record('failed', $user, 'sanctum');
            $blocked = $user->status === UserStatus::Blocked;
            throw new ApiException(
                $blocked ? 'account_blocked' : 'account_suspended',
                $blocked ? 'Your account has been blocked. Please contact support.' : 'Your account has been suspended or deactivated. Please contact support.',
                403
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken($validated['device_name'])->plainTextToken;
        $history->record('token_issued', $user, 'sanctum');

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => new UserResource($user->load('landlordProfile')),
            ],
        ]);
    }
}
