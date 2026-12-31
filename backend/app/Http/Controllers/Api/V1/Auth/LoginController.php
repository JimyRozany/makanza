<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\LoginHistoryRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class LoginController extends Controller
{
    /**
     * Handle user login.
     */
    public function login(LoginRequest $request, LoginHistoryRecorder $history): JsonResponse
    {
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $history->record('failed', $user, 'web', $credentials['email']);

            throw ValidationException::withMessages([
                'email' => [__('Invalid credentials.')],
            ]);
        }

        if (in_array($user->status, [UserStatus::Suspended, UserStatus::Deactivated, UserStatus::Blocked], true)) {
            $history->record('failed', $user, 'web');
            $blocked = $user->status === UserStatus::Blocked;
            throw new ApiException(
                $blocked ? 'account_blocked' : 'account_suspended',
                $blocked ? 'Your account has been blocked. Please contact support.' : 'Your account has been suspended or deactivated. Please contact support.',
                403
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();

        Auth::login($user, $request->boolean('remember', false));
        $history->record('login', $user, 'web');

        return (new UserResource($user->load('landlordProfile')))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Handle user logout.
     */
    public function logout(Request $request, LoginHistoryRecorder $history): Response
    {
        $user = $request->user();

        // Revoke the current Sanctum personal access token if present. A cookie (SPA) session carries a
        // TransientToken, which cannot be deleted; that session is ended below.
        $token = $user?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
        if ($user) {
            $history->record('logout', $user, $token instanceof PersonalAccessToken ? 'sanctum' : 'web');
        }

        // Invalidate web session if present
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
