<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->status === UserStatus::Pending) {
            $path = $request->path();
            $profileOrVerificationRoute = $path === 'api/v1/me'
                || str_starts_with($path, 'api/v1/me/')
                || str_starts_with($path, 'api/v1/email/')
                || $path === 'api/v1/logout'
                // 7.2-E: a pending student/owner may submit and follow verification (scenario 24).
                || $path === 'api/v1/tenant/verification-requests'
                || $path === 'api/v1/landlord/verification-requests';

            if ($profileOrVerificationRoute) {
                return $next($request);
            }

            throw new ApiException('account_pending', 'Your account is awaiting approval.', 403);
        }

        if ($user && $user->status !== UserStatus::Active) {
            // Revoke current personal access token if present
            // Cookie (SPA) sessions carry a TransientToken, which cannot be deleted (same cause as Stage B G15).
            if ($user->currentAccessToken() instanceof PersonalAccessToken) {
                $user->currentAccessToken()->delete();
            }

            // Invalidate web session if present
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $blocked = $user->status === UserStatus::Blocked;
            throw new ApiException(
                $blocked ? 'account_blocked' : 'account_suspended',
                $blocked ? 'Your account has been blocked. Please contact support.' : 'Your account has been suspended or deactivated. Please contact support.',
                403
            );
        }

        return $next($request);
    }
}
