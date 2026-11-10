<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /api/scores saves the one criterion the judge clicked and leaves the
 * others unscored (0), instead of filling them in.
 */
class ScoreStoreTest extends TestCase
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

    public function test_the_first_click_only_saves_that_criterion(): void
    {
        $this->score('creativity_score', 7)
            ->assertCreated()
            ->assertJsonPath('score.creativity_score', 7)
            ->assertJsonPath('score.link_score', 0)
            ->assertJsonPath('score.aesthetic_score', 0)
            ->assertJsonPath('score.total_score', 7);

        $this->assertDatabaseHas('scores', [
            'work_id' => $this->work->id,
            'user_id' => $this->judge->id,
            'creativity_score' => 7,
            'link_score' => 0,
            'aesthetic_score' => 0,
            'total_score' => 7,
        ]);
    }

    public function test_a_second_click_keeps_the_first_criterion(): void
    {
        $this->score('creativity_score', 7);
        $this->score('link_score', 5);

        $this->assertDatabaseCount('scores', 1);
        $this->assertDatabaseHas('scores', [
            'creativity_score' => 7,
            'link_score' => 5,
            'aesthetic_score' => 0,
            'total_score' => 12,
        ]);
    }

    /** @return array<string, array{mixed, mixed, string}> */
    public static function invalidScores(): array
    {
        return [
            'zero' => ['creativity_score', 0, 'score'],
            'above ten' => ['creativity_score', 11, 'score'],
            'fifty' => ['creativity_score', 50, 'score'],
            'not whole' => ['creativity_score', 7.5, 'score'],
            'missing score' => ['creativity_score', null, 'score'],
            'missing attribute' => [null, 7, 'attribute'],
            'unknown attribute' => ['total_score', 7, 'attribute'],
        ];
    }

    #[DataProvider('invalidScores')]
    public function test_an_invalid_score_is_rejected(mixed $attribute, mixed $value, string $field): void
    {
        $this->actingAs($this->judge)
            ->postJson('/api/scores', array_filter([
                'work_id' => $this->work->id,
                'attribute' => $attribute,
                'score' => $value,
            ], fn ($v) => $v !== null))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('scores', 0);
    }

    public function test_update_rejects_a_score_of_zero(): void
    {
        $this->score('creativity_score', 7);
        $id = Score::first()->id;

        $this->actingAs($this->judge)
            ->putJson("/api/scores/{$id}/update", [
                'work_id' => $this->work->id,
                'attribute' => 'creativity_score',
                'score' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('score');

        $this->assertDatabaseHas('scores', ['id' => $id, 'creativity_score' => 7]);
    }
}
