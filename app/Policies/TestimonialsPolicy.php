<?php

namespace App\Policies;

use App\Models\Testimonials;
use App\Models\User;
use App\Policies\Concerns\ChecksTeam;

/**
 * Anyone who can open Nova, within their own team (there was no policy, so no team check).
 */
class TestimonialsPolicy
{
    use ChecksTeam;

    public function viewAny(User $user): bool
    {
        return $user->is_organizer();
    }

    public function view(User $user, Testimonials $testimonial): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $testimonial);
    }

    public function create(User $user): bool
    {
        return $user->is_organizer();
    }

    public function update(User $user, Testimonials $testimonial): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $testimonial);
    }

    public function delete(User $user, Testimonials $testimonial): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $testimonial);
    }

    public function restore(User $user, Testimonials $testimonial): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $testimonial);
    }

    public function forceDelete(User $user, Testimonials $testimonial): bool
    {
        return $user->is_organizer() && $this->inTeam($user, $testimonial);
    }
}
