<?php

namespace Tests\Concerns;

use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * Livewire tests of admin pages skip the panel's middleware, so this sets
 * what it would: the panel, the country of the URL, and the user's current
 * team for the request (UseTenantAsCurrentTeam).
 */
trait InteractsWithFilament
{
    protected function actingInAdmin(User $user, Team $team): static
    {
        $user->current_team_id = $team->id;
        $user->syncOriginalAttribute('current_team_id');

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($team);
        Filament::bootCurrentPanel();

        return $this;
    }
}
