<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope to filter models by the authenticated user's current team.
 */
class CurrentTeam implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if ($user === null) {
            return;
        }

        if (! $user->is_super_admin()) {
            $builder->where($model->getTable().'.team_id', $user->current_team_id);
        }
    }
}
