<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * contest:add-to-parent, the works CSV row and who may open Nova.
 */
class RemainingCommandsAndGateTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();
        $this->team = Team::factory()->create(['link' => 'ro']);
    }

    public function test_add_to_parent_moves_award_winners_into_the_parent_contest(): void
    {
        $national = Contest::factory()->create(['team_id' => $this->team->id, 'phase' => 'national']);
        $local = Contest::factory()->create(['team_id' => $this->team->id, 'phase' => 'local', 'parent_contest_id' => $national->id]);
        $standalone = Contest::factory()->create(['team_id' => $this->team->id]);

        $winners = collect([1, 2, 3])->map(fn ($rank) => Work::factory()->create(['contest_id' => $local->id, 'award_rank' => $rank]));
        $fourth = Work::factory()->create(['contest_id' => $local->id, 'award_rank' => 4]);
        $noParent = Work::factory()->create(['contest_id' => $standalone->id, 'award_rank' => 1]);

        $this->artisan('contest:add-to-parent')->assertSuccessful();

        // Note: it moves the works (it doesn't copy them), see #29
        foreach ($winners as $work) {
            $this->assertSame($national->id, $work->fresh()->contest_id);
        }
        $this->assertSame($local->id, $fourth->fresh()->contest_id);
        $this->assertSame($standalone->id, $noParent->fresh()->contest_id);
    }

    public function test_only_organizers_and_above_can_open_nova(): void
    {
        config(['admin.panel' => 'nova']);

        foreach (['superadmin' => true, 'admin' => true, 'organizer' => true, 'judge' => false, 'teacher' => false, 'contestant' => false, 'user' => false] as $role => $allowed) {
            $user = User::factory()->create(['role' => $role, 'current_team_id' => $this->team->id]);

            $this->assertSame($allowed, Gate::forUser($user)->allows('viewNova'), $role);
        }

        // After the switch-over Nova is off for everyone
        config(['admin.panel' => 'filament']);
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->team->id]);
        $this->assertFalse(Gate::forUser($super)->allows('viewNova'));
    }

    public function test_the_site_root_sends_to_the_admin_login(): void
    {
        $this->get('/')->assertRedirect('/admin/login');
    }
}
