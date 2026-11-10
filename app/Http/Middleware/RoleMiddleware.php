<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle($request, Closure $next)
    {
        if (auth()->check() && in_array(auth()->user()->role, ['admin', 'organizer', 'superadmin'])) {
            return $next($request);
        }

        abort(403, 'Unauthorized action.');
    }
}
