<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Work as NovaWork;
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

    public function test_the_csv_row_has_the_works_data(): void
    {
        $contest = Contest::factory()->create(['team_id' => $this->team->id, 'name' => 'DAM 2026']);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'name' => 'River', 'file_path' => 'works/1/river.jpg', 'rank' => 2, 'total_score' => 27]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'Galati', 'type' => 'photo', 'age_group' => '10-14', 'mentor' => 'Ion', 'school' => 'School 1']);

        $row = NovaWork::exportRow($work->fresh(['details', 'contest', 'user']));

        $this->assertSame('River', $row['title']);
        $this->assertSame('Ana Pop', $row['name']);
        $this->assertSame(asset('storage/works/1/river.jpg'), $row['file_path']);
        $this->assertSame('DAM 2026', $row['contest_name']);
        $this->assertSame(['photo', '10-14', 'Galati'], [$row['type'], $row['age_group'], $row['city']]);
        $this->assertSame(2, $row['rank']);
        $this->assertStringContainsString('Teacher name: Ion', $row['work_details_contact']);
    }

    public function test_only_organizers_and_above_can_open_nova(): void
    {
        foreach (['superadmin' => true, 'admin' => true, 'organizer' => true, 'judge' => false, 'teacher' => false, 'contestant' => false, 'user' => false] as $role => $allowed) {
            $user = User::factory()->create(['role' => $role, 'current_team_id' => $this->team->id]);

            $this->assertSame($allowed, Gate::forUser($user)->allows('viewNova'), $role);
        }
    }

    public function test_the_site_root_sends_to_the_admin_login(): void
    {
        $this->get('/')->assertRedirect('/admin/login');
    }
}
