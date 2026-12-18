<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Licence check for every logged-in web page, LibreNMS' and Telequill's alike.
 * Added to the 'web' middleware group by App\Providers\TelequillServiceProvider, so
 * LibreNMS' routes/web.php does not need the 'license' middleware written into it.
 * Guests pass through (the login page must work), and so do the routes that must
 * keep working with a bad licence: replacing it, logging out, ZTP and TFTP downloads.
 */
class TelequillLicenseGate
{
    /** @var list<string> */
    private const EXEMPT_ROUTES = [
        'license.upload',
        'license.upload-key',
        'logout',
        'login',
        'tftp.download',
        'ztp.config',
        'js.routes',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || in_array($request->route()?->getName(), self::EXEMPT_ROUTES, true)) {
            return $next($request);
        }

        return app(CheckLicense::class)->handle($request, $next);
    }
}
