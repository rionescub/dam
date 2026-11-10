<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/scores/{work} returns the caller's own scores for a work of their
 * team: an empty list when they haven't scored it yet, never a 403.
 */
class ScoreShowTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected Work $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['link' => 'ro']);

        User::factory()->create();

        $contest = Contest::factory()->create(['team_id' => $this->team->id]);

        $this->work = Work::factory()->create(['contest_id' => $contest->id]);
    }

    protected function judge(?Team $team = null): User
    {
        return User::factory()->create([
            'role' => 'judge',
            'current_team_id' => ($team ?? $this->team)->id,
        ]);
    }

    public function test_a_work_not_scored_yet_returns_an_empty_list(): void
    {
        $this->actingAs($this->judge())
            ->getJson("/api/scores/{$this->work->id}")
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_it_returns_only_the_callers_own_score(): void
    {
        $judge = $this->judge();

        $own = Score::factory()->create(['work_id' => $this->work->id, 'user_id' => $judge->id]);
        Score::factory()->create(['work_id' => $this->work->id, 'user_id' => $this->judge()->id]);

        $this->actingAs($judge)
            ->getJson("/api/scores/{$this->work->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $own->id);
    }

    public function test_a_work_of_another_team_is_not_found(): void
    {
        $other = Team::factory()->create(['link' => 'hu']);

        $this->actingAs($this->judge($other))
            ->getJson("/api/scores/{$this->work->id}")
            ->assertNotFound();
    }
}
