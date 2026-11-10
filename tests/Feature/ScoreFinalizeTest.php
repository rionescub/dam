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
 * A judge can only finalize a score with all three criteria given, and a
 * finalized score can't be changed.
 */
class ScoreFinalizeTest extends TestCase
{
    use RefreshDatabase;

    protected User $judge;

    protected Work $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-25 12:00:00'));

        $team = Team::factory()->create(['link' => 'ro']);

        $this->judge = User::factory()->create([
            'role' => 'judge',
            'current_team_id' => $team->id,
        ]);

        $contest = Contest::factory()->create([
            'team_id' => $team->id,
            'jury_date' => '2026-10-20 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);

        $this->work = Work::factory()->create(['contest_id' => $contest->id]);
    }

    protected function scoreOf(int $creativity, int $link, int $aesthetic): Score
    {
        return Score::factory()->create([
            'work_id' => $this->work->id,
            'user_id' => $this->judge->id,
            'creativity_score' => $creativity,
            'link_score' => $link,
            'aesthetic_score' => $aesthetic,
        ]);
    }

    protected function finalize()
    {
        return $this->actingAs($this->judge)->putJson("/api/scores/{$this->work->id}/finalize");
    }

    public function test_a_work_never_scored_cannot_be_finalized(): void
    {
        $this->finalize()
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Score all three criteria before finalizing.');

        $this->assertDatabaseCount('scores', 0);
    }

    public function test_an_incomplete_score_cannot_be_finalized(): void
    {
        $score = $this->scoreOf(7, 0, 4);

        $this->finalize()->assertUnprocessable();

        $this->assertFalse((bool) $score->fresh()->is_finalized);
    }

    public function test_a_complete_score_is_finalized(): void
    {
        $score = $this->scoreOf(7, 5, 4);

        $this->finalize()->assertOk();

        $this->assertTrue((bool) $score->fresh()->is_finalized);
    }

    public function test_a_finalized_score_cannot_be_changed(): void
    {
        $score = $this->scoreOf(7, 5, 4);
        $this->finalize();

        $this->actingAs($this->judge)
            ->postJson('/api/scores', [
                'work_id' => $this->work->id,
                'attribute' => 'creativity_score',
                'score' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->judge)
            ->putJson("/api/scores/{$score->id}/update", [
                'work_id' => $this->work->id,
                'attribute' => 'creativity_score',
                'score' => 1,
            ])
            ->assertForbidden();

        $this->assertSame(7, (int) $score->fresh()->creativity_score);
    }
}
