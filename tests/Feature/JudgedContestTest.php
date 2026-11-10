<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * When two contests of a team are being judged at once, the works and scores
 * lists both use the one with the latest jury date.
 */
class JudgedContestTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlapping_judging_windows_pick_the_latest_jury_date_everywhere(): void
    {
        $this->travelTo(Carbon::parse('2026-10-25 12:00:00'));

        $team = Team::factory()->create(['link' => 'ro']);
        $judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $team->id]);

        // The earlier one is created first, so an unordered query picks it.
        $earlier = Contest::factory()->create([
            'team_id' => $team->id,
            'jury_date' => '2026-10-15 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);
        $later = Contest::factory()->create([
            'team_id' => $team->id,
            'jury_date' => '2026-10-22 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);

        $laterWork = Work::factory()->create(['contest_id' => $later->id]);
        $earlierWork = Work::factory()->create(['contest_id' => $earlier->id]);

        Score::factory()->create(['work_id' => $laterWork->id, 'user_id' => $judge->id]);
        Score::factory()->create(['work_id' => $earlierWork->id, 'user_id' => $judge->id]);

        $this->assertTrue(Contest::currentlyJudged($team->id)->is($later));

        $this->actingAs($judge)
            ->getJson('/api/works')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $laterWork->id);

        $this->actingAs($judge)
            ->getJson('/api/scores')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.work_id', $laterWork->id);
    }

    public function test_no_contest_being_judged_is_not_found(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 12:00:00'));

        $team = Team::factory()->create(['link' => 'ro']);
        $judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $team->id]);

        $this->assertNull(Contest::currentlyJudged($team->id));

        $this->actingAs($judge)->getJson('/api/works')->assertNotFound();
        $this->actingAs($judge)->getJson('/api/scores')->assertOk()->assertExactJson([]);
    }
}
