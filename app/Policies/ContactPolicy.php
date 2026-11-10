<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;
use App\Policies\Concerns\ChecksTeam;

/**
 * Anyone who can open Nova, within their own team (there was no policy, so no team check).
 */
class ContactPolicy
{
    use ChecksTeam;

    public function viewAny(User $user): bool
    {
        return $user->is_organizer();
    }

    public function view(User $user, Contact $contact): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $contact);
    }

    public function create(User $user): bool
    {
        return $user->is_organizer();
    }

    public function update(User $user, Contact $contact): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $contact);
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $contact);
    }

    public function restore(User $user, Contact $contact): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $contact);
    }

    public function forceDelete(User $user, Contact $contact): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $contact);
    }
}
