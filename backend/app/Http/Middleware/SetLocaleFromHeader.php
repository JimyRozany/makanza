<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sets the app locale from Accept-Language, limited to config('app.supported_locales'). */
class SetLocaleFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('app.supported_locales', ['en']);
        app()->setLocale($request->getPreferredLanguage($supported) ?? $supported[0]);

        return $next($request);
    }
}
