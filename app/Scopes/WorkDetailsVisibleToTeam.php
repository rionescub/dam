<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Details of the works the user can see (WorkVisibleToTeam, which whereHas
 * applies to the work), so the Works list shows category and age group of
 * the international copies too.
 */
class WorkDetailsVisibleToTeam implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if ($user === null || $user->is_super_admin()) {
            return;
        }

        $builder->whereHas('work');
    }
}
