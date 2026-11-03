<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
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

        if ($user && $user->status !== UserStatus::Active) {
            // Revoke current personal access token if present
            if ($user->currentAccessToken()) {
                $user->currentAccessToken()->delete();
            }

            // Invalidate web session if present
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw new ApiException(
                'account_suspended',
                'Your account has been suspended or deactivated. Please contact support.',
                403
            );
        }

        return $next($request);
    }
}
