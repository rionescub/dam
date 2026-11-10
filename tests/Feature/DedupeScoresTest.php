<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Before the unique index on scores (work_id, user_id) can be added,
 * scores:dedupe removes the extra rows, and the migration refuses to run
 * while any are left.
 *
 * The tests change the schema. SQLite rolls that back with the test
 * transaction; MySQL can't, so they are skipped there (the migration was
 * checked on MySQL by hand: dedupe, migrate, rollback and migrate again).
 */
class DedupeScoresTest extends TestCase
{
    use RefreshDatabase;

    protected object $migration;

    protected Work $work;

    protected User $judge;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Changes the schema, which only SQLite rolls back with the test transaction.');
        }

        $this->migration = require database_path('migrations/2026_11_10_120000_add_unique_work_user_index_to_scores_table.php');

        // The state before the migration: duplicates were possible
        $this->migration->down();

        $team = Team::factory()->create(['link' => 'ro']);
        $this->judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $team->id]);
        $contest = Contest::factory()->create(['team_id' => $team->id]);
        $this->work = Work::factory()->create(['contest_id' => $contest->id]);
    }

    protected function scoreRow(array $attributes = []): Score
    {
        return Score::factory()->create(array_merge([
            'work_id' => $this->work->id,
            'user_id' => $this->judge->id,
        ], $attributes));
    }

    public function test_dedupe_lists_duplicates_and_deletes_only_with_force(): void
    {
        $this->scoreRow(['updated_at' => now()]);
        $finalized = $this->scoreRow(['updated_at' => now()->subDay()]);
        $finalized->forceFill(['is_finalized' => true])->saveQuietly();
        $this->scoreRow()->delete();

        $this->artisan('scores:dedupe')
            ->expectsOutputToContain('2 extra score row(s) found')
            ->assertSuccessful();

        $this->assertDatabaseCount('scores', 3);

        $this->artisan('scores:dedupe --force')->assertSuccessful();

        $this->assertDatabaseCount('scores', 1);
        $this->assertDatabaseHas('scores', ['id' => $finalized->id]);

        // Now the index can be added
        $this->migration->up();
    }

    public function test_dedupe_reports_when_there_is_nothing_to_do(): void
    {
        $this->scoreRow();

        $this->artisan('scores:dedupe')
            ->expectsOutput('No duplicate scores.')
            ->assertSuccessful();

        $this->migration->up();
    }

    public function test_the_migration_refuses_to_run_while_duplicates_exist(): void
    {
        $this->scoreRow();
        $this->scoreRow();

        try {
            $this->migration->up();
            $this->fail('The migration ran with duplicate scores.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('scores:dedupe', $e->getMessage());
        }

        $this->assertDatabaseCount('scores', 2);
    }
}
