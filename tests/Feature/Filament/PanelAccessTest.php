<?php

namespace Tests\Feature\Filament;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * The Filament admin (/admin) lets in the same people as Nova (organizers
 * and up), only in their own country, and applies the team scopes for the
 * country in the URL without changing the user's saved current team.
 */
class PanelAccessTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
    }

    public function test_organizers_and_up_get_in_to_their_own_country(): void
    {
        foreach (['organizer', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role, 'current_team_id' => $this->romania->id]);

            $this->actingAs($user)->get('/admin/ro')->assertOk();
        }
    }

    public function test_judges_and_participants_are_refused(): void
    {
        foreach (['judge', 'participant'] as $role) {
            $user = User::factory()->create(['role' => $role, 'current_team_id' => $this->romania->id]);

            $this->actingAs($user)->get('/admin/ro')->assertForbidden();
        }
    }

    public function test_a_national_admin_cannot_open_another_country(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);

        $this->actingAs($admin)->get('/admin/hu')->assertNotFound();
    }

    public function test_a_member_of_two_teams_can_switch_between_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
        $admin->teams()->attach($this->hungary);

        $this->actingAs($admin)->get('/admin/hu')->assertOk();
    }

    public function test_a_superadmin_can_open_every_country(): void
    {
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);

        $this->actingAs($super)->get('/admin/ro')->assertOk();
        $this->actingAs($super)->get('/admin/hu')->assertOk();
    }

    public function test_the_admin_opens_on_the_users_own_country(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->hungary->id]);

        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/hu');
    }

    public function test_the_country_in_the_url_scopes_queries_without_saving_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
        $admin->teams()->attach($this->hungary);

        Contest::factory()->create(['team_id' => $this->romania->id, 'name' => 'RO contest']);
        Contest::factory()->create(['team_id' => $this->hungary->id, 'name' => 'HU contest']);

        $this->actingAs($admin)->get('/admin/hu')->assertOk();

        // The logged-in user object now carries Hungary for the team scopes…
        $this->assertSame(['HU contest'], Contest::query()->pluck('name')->all());
        // …but nothing was saved: Nova, the API and other tabs keep Romania.
        $this->assertSame($this->romania->id, $admin->fresh()->current_team_id);
        $this->assertFalse($admin->isDirty('current_team_id'));
    }
}
