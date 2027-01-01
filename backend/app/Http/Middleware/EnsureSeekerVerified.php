<?php

namespace App\Http\Middleware;

use App\Support\IdentityVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** D116: blocks a seeker's contact actions (conversation, viewing request, booking) with 403 `identity_unverified` until identity is verified. */
class EnsureSeekerVerified
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null) {
            IdentityVerification::assertSeekerVerified($user);
        }

        return $next($request);
    }
}
