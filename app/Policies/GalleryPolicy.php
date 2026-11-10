<?php

namespace App\Policies;

use App\Models\Gallery;
use App\Models\User;
use App\Policies\Concerns\ChecksTeam;

/**
 * Anyone who can open Nova, within their own team (there was no policy, so no team check).
 */
class GalleryPolicy
{
    use ChecksTeam;

    public function viewAny(User $user): bool
    {
        return $user->is_organizer();
    }

    public function view(User $user, Gallery $gallery): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $gallery);
    }

    public function create(User $user): bool
    {
        return $user->is_organizer();
    }

    public function update(User $user, Gallery $gallery): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $gallery);
    }

    public function delete(User $user, Gallery $gallery): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $gallery);
    }

    public function restore(User $user, Gallery $gallery): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $gallery);
    }

    public function forceDelete(User $user, Gallery $gallery): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $gallery);
    }
}
