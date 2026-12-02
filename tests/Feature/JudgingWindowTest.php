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
 * Judges see the works and can score them from the jury date and time until
 * the ceremony date and time (a date-only ceremony date: the whole day), and
 * nowhere outside that window.
 */
class JudgingWindowTest extends TestCase
{
    use RefreshDatabase;

    protected User $judge;

    protected Work $work;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->create(['link' => 'ro']);

        $this->judge = User::factory()->create([
            'role' => 'judge',
            'current_team_id' => $team->id,
        ]);

        // Dates stored with times of day, as entered in Nova.
        $contest = Contest::factory()->create([
            'team_id' => $team->id,
            'start_date' => '2026-09-01 00:00:00',
            'end_date' => '2026-10-14 23:59:00',
            'jury_date' => '2026-10-20 10:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);

        $this->work = Work::factory()->create(['contest_id' => $contest->id]);
    }

    protected function assertJudgingOpen(): void
    {
        $this->actingAs($this->judge)
            ->getJson('/api/works')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->work->id);

        foreach (['creativity_score', 'link_score', 'aesthetic_score'] as $attribute) {
            $this->actingAs($this->judge)
                ->postJson('/api/scores', [
                    'work_id' => $this->work->id,
                    'attribute' => $attribute,
                    'score' => 7,
                ])
                ->assertCreated();
        }

        $this->actingAs($this->judge)
            ->putJson("/api/scores/{$this->work->id}/finalize")
            ->assertOk();
    }

    protected function assertJudgingClosed(): void
    {
        $this->actingAs($this->judge)
            ->getJson('/api/works')
            ->assertNotFound();

        $this->actingAs($this->judge)
            ->postJson('/api/scores', [
                'work_id' => $this->work->id,
                'attribute' => 'creativity_score',
                'score' => 7,
            ])
            ->assertForbidden();

        $this->actingAs($this->judge)
            ->putJson("/api/scores/{$this->work->id}/finalize")
            ->assertForbidden();

        $this->assertDatabaseCount('scores', 0);
    }

    public function test_judging_is_closed_between_the_end_of_submissions_and_the_jury_day(): void
    {
        $this->travelTo(Carbon::parse('2026-10-17 12:00:00'));

        $this->assertJudgingClosed();
    }

    public function test_judging_is_closed_on_the_jury_day_before_the_jury_time(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 09:59:00'));

        $this->assertJudgingClosed();
    }

    public function test_judging_opens_at_the_jury_time(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 10:00:00'));

        $this->assertJudgingOpen();
    }

    public function test_a_ceremony_time_closes_judging_at_that_time(): void
    {
        $this->work->contest->forceFill(['ceremony_date' => '2026-11-07 16:00:00'])->save();

        $this->travelTo(Carbon::parse('2026-11-07 15:59:00'));
        $this->assertJudgingOpen();

        // assertJudgingClosed() expects no scores at all
        Score::withoutGlobalScopes()->forceDelete();

        $this->travelTo(Carbon::parse('2026-11-07 16:00:01'));
        $this->assertJudgingClosed();
    }

    public function test_judging_stays_open_for_the_whole_ceremony_day(): void
    {
        $this->travelTo(Carbon::parse('2026-11-07 15:00:00'));

        $this->assertJudgingOpen();
    }

    public function test_judging_is_closed_the_day_after_the_ceremony(): void
    {
        $this->travelTo(Carbon::parse('2026-11-08 00:00:01'));

        $this->assertJudgingClosed();
    }

    public function test_a_judge_sees_their_scores_only_while_judging_is_open(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 11:00:00'));

        $this->actingAs($this->judge)->postJson('/api/scores', [
            'work_id' => $this->work->id,
            'attribute' => 'creativity_score',
            'score' => 7,
        ]);

        $this->actingAs($this->judge)->getJson('/api/scores')->assertOk()->assertJsonCount(1);

        $this->travelTo(Carbon::parse('2026-11-08 09:00:00'));

        $this->actingAs($this->judge)->getJson('/api/scores')->assertOk()->assertJsonCount(0);
    }
}
