<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * Send email verification notification.
     */
    public function sendNotification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json([
                'data' => [
                    'message' => 'Email is already verified.',
                ],
            ]);
        }

        $request->user()->sendEmailVerificationNotification();

        return response()->json([
            'data' => [
                'message' => 'Verification link sent successfully.',
            ],
        ]);
    }

    /**
     * Mark authenticated or specified user's email as verified.
     */
    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Invalid or expired verification link.');
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'data' => [
                    'message' => 'Email is already verified.',
                ],
            ]);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json([
            'data' => [
                'message' => 'Email verified successfully.',
            ],
        ]);
    }
}
