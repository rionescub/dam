<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use Closure;
use Illuminate\Http\Request;

/**
 * An admin viewing dam-fe as another user can look, not act: no scoring,
 * uploads or profile changes in that user's name.
 */
class ImpersonationIsReadOnly
{
    /** Requests allowed while impersonating besides GET/HEAD: ending it. */
    protected const ALLOWED = ['api/logout', 'api/impersonate/stop'];

    public function __construct(protected Impersonation $impersonation)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethodSafe() || $request->is(self::ALLOWED) || ! $request->bearerToken()) {
            return $next($request);
        }

        $token = auth('sanctum')->user()?->currentAccessToken();

        if ($this->impersonation->isImpersonating($token)) {
            return response()->json(['message' => 'Read-only while viewing as another user.'], 403);
        }

        return $next($request);
    }
}
