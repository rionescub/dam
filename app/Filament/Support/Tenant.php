<?php

namespace App\Filament\Support;

use App\Models\Contest;
use App\Models\User;
use App\Models\Work;
use App\Scopes\WorkVisibleToTeam;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queries limited to the country in the admin's URL. Everyone but
 * superadmins already gets that from the model scopes; superadmins skip
 * them, so the country is added here.
 */
class Tenant
{
    public static function id(): ?int
    {
        return auth()->user()?->current_team_id;
    }

    public static function contests(): Builder
    {
        return Contest::query()->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('contests.team_id', self::id()));
    }

    /** The country's own works (international copies excluded). */
    public static function works(): Builder
    {
        return Work::query()->withoutGlobalScope(WorkVisibleToTeam::class)
            ->whereIn('works.contest_id', self::contests()->select('contests.id'));
    }

    public static function users(): Builder
    {
        return User::query()->where('users.current_team_id', self::id());
    }
}
