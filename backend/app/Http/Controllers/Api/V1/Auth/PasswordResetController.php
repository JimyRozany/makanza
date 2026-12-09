<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\LoginHistoryRecorder;
use App\Services\UserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Send password reset link to user.
     * Always returns 200 to prevent user enumeration.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Send reset link if user exists
        Password::broker()->sendResetLink($validated);

        return response()->json([
            'data' => [
                'message' => 'If your email is registered in our platform, a password reset link has been sent.',
            ],
        ]);
    }

    /**
     * Reset password using token. Also completes a staff invitation (7.2-B).
     */
    public function resetPassword(ResetPasswordRequest $request, UserAccountService $accounts, LoginHistoryRecorder $history): JsonResponse
    {
        $credentials = $request->validated();

        $status = Password::broker()->reset(
            $credentials,
            function ($user, $password) use ($accounts, $history) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                // A staff-created (invited) pending account is activated by setting its password (DATABASE §4.8).
                $history->record('password_reset', $user, 'web');
                $accounts->acceptInvitation($user);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'data' => [
                'message' => 'Your password has been reset successfully.',
            ],
        ]);
    }
}
