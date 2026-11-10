<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksTeam;
use App\Models\Score;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ScorePolicy
{
    use ChecksTeam;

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
    public function view(User $user, Score $Score): bool
    {
        return ($user->is_organizer() || $user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Score);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->is_admin() || $user->is_super_admin();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Score $Score): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Score);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Score $Score): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Score);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Score $Score): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Score);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Score $Score): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Score);
    }
}
