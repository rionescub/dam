<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Policies\Concerns\ChecksTeam;

/**
 * Anyone who can open Nova, within their own team (there was no policy, so no team check).
 * Details of their works' international copies are visible (WorkVisibleToTeam), read-only.
 */
class WorkDetailsPolicy
{
    use ChecksTeam;

    public function viewAny(User $user): bool
    {
        return $user->is_organizer();
    }

    public function view(User $user, WorkDetails $details): bool
    {
        return $user->is_organizer() && ($this->inTeam($user, $details) || Work::whereKey($details->work_id)->exists());
    }

    public function create(User $user): bool
    {
        return $user->is_organizer();
    }

    public function update(User $user, WorkDetails $details): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $details);
    }

    public function delete(User $user, WorkDetails $details): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $details);
    }

    public function restore(User $user, WorkDetails $details): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $details);
    }

    public function forceDelete(User $user, WorkDetails $details): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $details);
    }
}
