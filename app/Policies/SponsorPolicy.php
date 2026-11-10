<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksTeam;
use App\Models\User;
use App\Models\Sponsor;
use Illuminate\Auth\Access\Response;

class SponsorPolicy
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
    public function view(User $user, Sponsor $sponsor): bool
    {
        return ($user->is_organizer() || $user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $sponsor);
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
    public function update(User $user, Sponsor $sponsor): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $sponsor);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Sponsor $Sponsor): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Sponsor);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Sponsor $Sponsor): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Sponsor);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Sponsor $Sponsor): bool
    {
        return ($user->is_admin() || $user->is_super_admin())
            && $this->inTeam($user, $Sponsor);
    }
}
