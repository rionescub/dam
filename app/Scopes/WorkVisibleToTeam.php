<?php

namespace App\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\DB;

/**
 * Works of the user's team. Nova users (organizers and admins) also see the
 * copies of their team's works sent to the international contest, read-only
 * (WorkPolicy): judges and participants don't, so their lists never show a
 * work twice.
 */
class WorkVisibleToTeam implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if ($user === null || $user->is_super_admin()) {
            return;
        }

        static::constrain($builder, $user);
    }

    public static function constrain(Builder $builder, User $user): Builder
    {
        $teamId = $user->current_team_id;
        $inTeam = fn (Builder $contest) => $contest->withoutGlobalScope(CurrentTeam::class)->where('team_id', $teamId);

        if (! $user->is_organizer()) {
            return $builder->whereHas('contest', $inTeam);
        }

        // Ids of the team's works, as a derived table: MySQL refuses a subquery
        // on `works` itself in UPDATE/DELETE on works (error 1093) otherwise.
        $teamWorkIds = DB::table('works')
            ->join('contests', 'contests.id', '=', 'works.contest_id')
            ->whereNull('contests.deleted_at')
            ->where('contests.team_id', $teamId)
            ->select('works.id');

        return $builder->where(function (Builder $query) use ($inTeam, $teamWorkIds) {
            $query->whereHas('contest', $inTeam)
                ->orWhereIn(
                    $query->qualifyColumn('source_work_id'),
                    fn ($sub) => $sub->select('team_works.id')->fromSub($teamWorkIds, 'team_works')
                );
        });
    }
}
