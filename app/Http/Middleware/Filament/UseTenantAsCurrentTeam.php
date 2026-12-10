<?php

namespace App\Http\Middleware\Filament;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The team global scopes (CurrentTeam, ContestTeam, WorkTeam…) and the
 * policies (ChecksTeam) read the user's current_team_id. In the admin the
 * country comes from the URL (/admin/{link}/...), so for this request the
 * user's current_team_id is set to it. It is only changed in memory, never
 * saved: Nova, the API and other browser tabs keep their own team.
 */
class UseTenantAsCurrentTeam
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        $user = $request->user();

        if ($tenant && $user) {
            $user->current_team_id = $tenant->getKey();
            $user->syncOriginalAttribute('current_team_id');
        }

        return $next($request);
    }
}
