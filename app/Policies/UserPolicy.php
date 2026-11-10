<?php

namespace App\Policies;

use App\Models\User;

/**
 * Superadmins manage every user. Admins manage the users of their own team,
 * never superadmins; organizers can look at their team's users.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_organizer();
    }

    public function view(User $user, User $model): bool
    {
        return $user->is_super_admin()
            || ($user->is_organizer() && $this->sameTeamNotSuperadmin($user, $model));
    }

    public function create(User $user): bool
    {
        return $user->is_admin();
    }

    public function update(User $user, User $model): bool
    {
        return $this->manages($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->manages($user, $model);
    }

    public function restore(User $user, User $model): bool
    {
        return $this->manages($user, $model);
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $this->manages($user, $model);
    }

    protected function manages(User $user, User $model): bool
    {
        return $user->is_super_admin()
            || ($user->is_admin() && $this->sameTeamNotSuperadmin($user, $model));
    }

    /** Admins used to be able to edit anyone, superadmins included (and so take over their accounts). */
    protected function sameTeamNotSuperadmin(User $user, User $model): bool
    {
        return ! $model->is_super_admin()
            && (int) $model->current_team_id === (int) $user->current_team_id;
    }
}
