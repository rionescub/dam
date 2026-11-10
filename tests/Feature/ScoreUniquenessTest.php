<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A judge has at most one score per work: the database enforces it, quick
 * double clicks end up in one row, and scores:dedupe cleans up old duplicates.
 */
class ScoreUniquenessTest extends TestCase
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

    protected function score(string $attribute, int $value)
    {
        return $this->actingAs($this->judge)->postJson('/api/scores', [
            'work_id' => $this->work->id,
            'attribute' => $attribute,
            'score' => $value,
        ]);
    }

    protected function scoreRow(array $attributes = []): Score
    {
        return Score::factory()->create(array_merge([
            'work_id' => $this->work->id,
            'user_id' => $this->judge->id,
        ], $attributes));
    }

    public function test_the_database_rejects_a_second_score_for_the_same_judge_and_work(): void
    {
        $this->scoreRow();

        $this->expectException(UniqueConstraintViolationException::class);

        $this->scoreRow();
    }

    public function test_a_judge_can_score_again_after_an_admin_deleted_their_score(): void
    {
        $old = $this->scoreRow(['creativity_score' => 9, 'link_score' => 9, 'aesthetic_score' => 9]);
        $old->is_finalized = true;
        $old->save();
        $old->delete();

        $this->score('link_score', 4)
            ->assertCreated()
            ->assertJsonPath('score.creativity_score', 0)
            ->assertJsonPath('score.link_score', 4)
            ->assertJsonPath('score.is_finalized', false);

        $this->assertDatabaseCount('scores', 1);
        $this->assertNull($old->fresh()->deleted_at);
    }

    public function test_a_click_that_loses_the_race_is_saved_into_the_first_clicks_row(): void
    {
        // Simulate the other request inserting the judge's score just before this one does.
        Score::creating(function (Score $score) {
            static $raced = false;

            if (! $raced) {
                $raced = true;
                DB::table('scores')->insert([
                    'work_id' => $score->work_id,
                    'user_id' => $score->user_id,
                    'creativity_score' => 6,
                    'link_score' => 0,
                    'aesthetic_score' => 0,
                    'total_score' => 6,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->score('link_score', 4)->assertCreated();

        $this->assertDatabaseCount('scores', 1);
        $this->assertDatabaseHas('scores', [
            'creativity_score' => 6,
            'link_score' => 4,
            'total_score' => 10,
        ]);
    }

    public function test_dedupe_lists_duplicates_and_deletes_only_with_force(): void
    {
        Schema::table('scores', fn ($table) => $table->dropUnique(['work_id', 'user_id']));

        $open = $this->scoreRow(['updated_at' => now()]);
        $finalized = $this->scoreRow(['updated_at' => now()->subDay()]);
        $finalized->forceFill(['is_finalized' => true])->saveQuietly();
        $deleted = $this->scoreRow();
        $deleted->delete();

        $this->artisan('scores:dedupe')
            ->expectsOutputToContain('2 extra score row(s) found')
            ->assertSuccessful();

        $this->assertDatabaseCount('scores', 3);

        $this->artisan('scores:dedupe --force')->assertSuccessful();

        $this->assertDatabaseCount('scores', 1);
        $this->assertDatabaseHas('scores', ['id' => $finalized->id]);
    }

    public function test_dedupe_reports_when_there_is_nothing_to_do(): void
    {
        $this->scoreRow();

        $this->artisan('scores:dedupe')
            ->expectsOutput('No duplicate scores.')
            ->assertSuccessful();
    }
}
