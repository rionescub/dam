<?php

namespace App\Policies\Concerns;

use App\Models\Contest;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\Eloquent\Model;

/**
 * Nova loads a single record without the team global scopes (detail, update,
 * delete), so policies must check the team themselves.
 */
trait ChecksTeam
{
    /** Superadmins, or the record belongs to the user's current team. */
    protected function inTeam(User $user, Model $model): bool
    {
        return $user->is_super_admin()
            || (int) $this->teamOf($model) === (int) $user->current_team_id;
    }

    /** The team a record belongs to: its own team_id, or through its contest / work. */
    protected function teamOf(Model $model): ?int
    {
        if ($model->getAttribute('team_id') !== null || in_array('team_id', $model->getFillable(), true)) {
            return $model->getAttribute('team_id');
        }

        if ($model->getAttribute('contest_id') !== null) {
            return Contest::withoutGlobalScopes()->whereKey($model->contest_id)->value('team_id');
        }

        if ($model->getAttribute('work_id') !== null) {
            $contestId = Work::withoutGlobalScopes()->whereKey($model->work_id)->value('contest_id');

            return Contest::withoutGlobalScopes()->whereKey($contestId)->value('team_id');
        }

        return null;
    }
}
