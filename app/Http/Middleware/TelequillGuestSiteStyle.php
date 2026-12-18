<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * LibreNMS' layout saves the light/dark style with a POST to ajax.set-style on every page,
 * the login page too, where it fails with 401 because nobody is logged in yet.
 * For guests, answer it with an empty 204 instead. Added to the 'web' middleware group by
 * App\Providers\TelequillServiceProvider, so html/js/librenms.js stays LibreNMS'.
 */
class TelequillGuestSiteStyle
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() && $request->route()?->getName() === 'ajax.set-style') {
            return response()->noContent();
        }

        return $next($request);
    }
}
