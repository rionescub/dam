<?php

namespace App\Policies;

use App\Models\Contest;
use App\Models\User;
use App\Models\Work;
use Illuminate\Auth\Access\Response;

class WorkPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_organizer() || $user->is_admin() || $user->is_super_admin();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Work $work): bool
    {
        return $user->is_organizer() || $user->is_admin() || $user->is_super_admin();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->is_organizer() || $user->is_admin() || $user->is_super_admin();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Work $work): bool
    {
        return ($user->is_organizer() || $user->is_admin() || $user->is_super_admin())
            && $this->inUsersTeam($user, $work);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Work $work): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inUsersTeam($user, $work);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Work $work): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inUsersTeam($user, $work);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Work $work): bool
    {
        return ($user->is_admin()   || $user->is_super_admin())
            && $this->inUsersTeam($user, $work);
    }

    /**
     * Only works of the user's own team can be changed: the international
     * copies national admins can see are read-only for them.
     */
    protected function inUsersTeam(User $user, Work $work): bool
    {
        if ($user->is_super_admin()) {
            return true;
        }

        $teamId = Contest::withoutGlobalScopes()->whereKey($work->contest_id)->value('team_id');

        return (int) $teamId === (int) $user->current_team_id;
    }
}
