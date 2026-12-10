<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Every admin resource. Filament's own tenancy is off: it would add a global
 * scope to the model for the whole request, which also hides other
 * countries' records from services that need them (the international send
 * looks up the EN contest from a national contest's page). Instead the
 * existing team scopes do the work, exactly as in Nova and the API: UseTenantAsCurrentTeam sets the
 * user's current team to the country in the URL, and the global scopes
 * (WorkVisibleToTeam, WorkTeam, ContestTeam…) limit every query to it,
 * including a national admin's international copies (#22).
 *
 * Superadmins skip those scopes everywhere, so for them the resource adds
 * the country of the URL itself (constrainToTenant()).
 */
trait ScopedByTeamScopes
{
    public static function isScopedToTenant(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user?->is_super_admin() ? static::constrainToTenant($query, $user) : $query;
    }

    /**
     * The superadmin's query limited to the country in the URL (their current
     * team for this request). Default: the record's own team_id.
     */
    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query->where($query->qualifyColumn('team_id'), $user->current_team_id);
    }
}
