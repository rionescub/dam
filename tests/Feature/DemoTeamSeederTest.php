<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Repositories\TeamSettingsRepository;
use Database\Seeders\DemoTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DemoTeamSeeder gives every team users, contests, works and page content,
 * without touching what a team already set.
 */
class DemoTeamSeederTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['name' => 'Romania', 'link' => 'ro']);
    }

    public function test_it_gives_each_team_users_contests_works_and_page_text(): void
    {
        $hungary = Team::factory()->create(['name' => 'Hungary', 'link' => 'hu']);

        $this->seed(DemoTeamSeeder::class);

        foreach ([$this->romania, $hungary] as $team) {
            $contests = Contest::withoutGlobalScopes()->where('team_id', $team->id)->pluck('id');
            $this->assertCount(3, $contests);
            $this->assertSame(5, Work::withoutGlobalScopes()->whereIn('contest_id', $contests)->count());
            // Works the admin's form can save as they are: an English title and a category it offers
            $work = Work::withoutGlobalScopes()->whereIn('contest_id', $contests)->with('details')->first();
            $this->assertSame($work->name, $work->title_en);
            $this->assertSame('artwork', $work->details->type);
            $this->assertTrue(User::where('email', "judge@{$team->link}.demo.test")->where('current_team_id', $team->id)->exists());

            $settings = new TeamSettingsRepository($team->id);
            $this->assertSame('Danube Art Master '.now()->year, $settings->getSetting('home_title'));
            $this->assertSame('About Us', $settings->getSetting('about_us_page_name'));
            $this->assertSame("office@{$team->link}.demo.test", $settings->getSetting('email_1'));
        }
    }

    public function test_it_keeps_what_a_team_already_set_and_skips_the_emails(): void
    {
        (new TeamSettingsRepository($this->romania->id, 'homepage'))->setSetting('home_title', 'Artistul Dunării');

        $this->seed(DemoTeamSeeder::class);

        $settings = new TeamSettingsRepository($this->romania->id);
        $this->assertSame('Artistul Dunării', $settings->getSetting('home_title'));
        $this->assertNull($settings->getSetting('email_user_confirmation'), 'custom emails would replace the built-in templates');
        $this->assertNull($settings->getSetting('email_work_confirmation'));
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->seed(DemoTeamSeeder::class);
        $counts = fn () => [DB::table('nova_settings')->count(), DB::table('contests')->count(), DB::table('works')->count(), DB::table('users')->count()];
        $first = $counts();

        $this->seed(DemoTeamSeeder::class);

        $this->assertSame($first, $counts());
    }
}
