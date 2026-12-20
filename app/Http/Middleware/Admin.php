<?php

namespace App\Http\Middleware;

use Closure;

class Admin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // Use the real (spatie) roles; the old menuroles column belonged to the removed menu module.
        if (!$request->user() || !$request->user()->hasAnyRole(['admin', 'super_admin'])) {
            abort(403);
        }
        return $next($request);
    }
}
