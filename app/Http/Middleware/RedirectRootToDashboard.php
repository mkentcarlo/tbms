<?php

namespace App\Http\Middleware;

use Closure;

/**
 * Sends "/" to "/dashboard" before routing happens.
 *
 * This is global middleware rather than a route because Laravel cannot match "/"
 * when the routes are cached and the app is served from a subfolder
 * (e.g. http://localhost/tbms/public/): it fails with
 * "The GET method is not supported for route /. Supported methods: HEAD."
 */
class RedirectRootToDashboard
{
    public function handle($request, Closure $next)
    {
        if ($request->path() === '/' && $request->isMethodSafe()) {
            $query = $request->getQueryString();

            return redirect('/dashboard' . ($query ? '?' . $query : ''));
        }

        return $next($request);
    }
}
