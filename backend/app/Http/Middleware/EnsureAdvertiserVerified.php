<?php

namespace App\Http\Middleware;

use App\Support\AdvertiserGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Stage R D106: blocks gated advertiser actions with 403 `identity_unverified` until identity is verified. */
class EnsureAdvertiserVerified
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            AdvertiserGate::assertVerified($user);
        }

        return $next($request);
    }
}
