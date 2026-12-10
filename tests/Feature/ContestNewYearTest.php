<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Nova\Actions\DuplicateContestForNewYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Fields\ActionFields;
use Tests\Concerns\SkipsUnlessNova;
use Tests\TestCase;

/**
 * A contest with works can't be re-dated into another year; admins create
 * next year's contest with "Duplicate for new year" instead.
 */
class ContestNewYearTest extends TestCase
{
    use RefreshDatabase, SkipsUnlessNova;

    protected User $admin;

    protected Team $team;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['link' => 'si']);

        $this->admin = User::factory()->create([
            'role' => 'superadmin',
            'current_team_id' => $this->team->id,
        ]);

        $this->contest = Contest::factory()->create([
            'name' => 'Postani Donavski umetnik 2025',
            'team_id' => $this->team->id,
            'phase' => 'local',
            'start_date' => '2025-09-24',
            'end_date' => '2025-10-27',
            'jury_date' => '2025-10-28',
            'ceremony_date' => '2025-11-07',
        ]);
    }

    /** Save the contest through Nova's update endpoint with a new set of dates. */
    protected function novaUpdate(array $dates)
    {
        $this->skipUnlessNova();

        return $this->actingAs($this->admin)->putJson("/nova-api/contests/{$this->contest->id}", array_merge([
            'name' => $this->contest->name,
            'phase' => $this->contest->phase,
            'rules' => $this->contest->rules,
            'description' => $this->contest->description,
            'creator' => $this->contest->user_id,
            'team_id' => $this->team->id,
        ], $dates));
    }

    protected function datesIn(int $year): array
    {
        return [
            'start_date' => "{$year}-09-24",
            'end_date' => "{$year}-10-14",
            'jury_date' => "{$year}-10-20",
            'ceremony_date' => "{$year}-11-07",
        ];
    }

    public function test_a_contest_with_works_cannot_move_to_another_year(): void
    {
        Work::factory()->count(2)->create(['contest_id' => $this->contest->id]);

        $this->novaUpdate($this->datesIn(2026))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date' => 'Duplicate for new year']);

        $this->assertSame('2025-09-24', $this->contest->fresh()->start_date->toDateString());
    }

    public function test_a_contest_with_works_can_change_dates_within_its_year(): void
    {
        Work::factory()->create(['contest_id' => $this->contest->id]);

        $this->novaUpdate(['start_date' => '2025-09-20'] + $this->datesIn(2025))->assertOk();
    }

    public function test_a_contest_without_works_can_move_to_another_year(): void
    {
        $this->novaUpdate($this->datesIn(2026))->assertOk();

        $this->assertSame('2026-09-24', $this->contest->fresh()->start_date->toDateString());
    }

    public function test_duplicate_creates_next_years_contest_with_judges_and_sponsors(): void
    {
        $judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $this->team->id]);
        $this->contest->users()->attach($judge);
        $sponsor = Sponsor::create(['name' => 'Danube Fund', 'team_id' => $this->team->id]);
        $this->contest->sponsors()->attach($sponsor);
        Work::factory()->create(['contest_id' => $this->contest->id]);

        $this->actingAs($this->admin);
        $response = (new DuplicateContestForNewYear)->handle(new ActionFields(collect(), collect()), collect([$this->contest]));

        $copy = Contest::where('name', 'Postani Donavski umetnik 2026')->sole();

        $this->assertSame("/resources/contests/{$copy->id}", $response['visit']['path']);
        $this->assertSame(
            ['2026-09-24', '2026-10-27', '2026-10-28', '2026-11-07'],
            [$copy->start_date->toDateString(), $copy->end_date->toDateString(), $copy->jury_date->toDateString(), $copy->ceremony_date->toDateString()]
        );
        $this->assertSame($this->team->id, (int) $copy->team_id);
        $this->assertSame('local', $copy->phase);
        $this->assertEquals([$judge->id], $copy->users()->pluck('users.id')->all());
        $this->assertEquals([$sponsor->id], $copy->sponsors()->pluck('sponsors.id')->all());
        $this->assertSame(0, $copy->works()->count());
        $this->assertSame(1, $this->contest->works()->count(), 'the old contest keeps its works');
    }

    public function test_duplicate_does_not_create_the_same_contest_twice(): void
    {
        $this->actingAs($this->admin);
        $action = new DuplicateContestForNewYear;
        $action->handle(new ActionFields(collect(), collect()), collect([$this->contest]));

        $response = $action->handle(new ActionFields(collect(), collect()), collect([$this->contest]));

        $this->assertArrayHasKey('danger', $response);
        $this->assertSame(1, Contest::where('name', 'Postani Donavski umetnik 2026')->count());
    }

    public function test_a_deleted_copy_does_not_block_a_new_one(): void
    {
        $this->actingAs($this->admin);
        $action = new DuplicateContestForNewYear;
        $action->handle(new ActionFields(collect(), collect()), collect([$this->contest]));
        Contest::where('name', 'Postani Donavski umetnik 2026')->sole()->delete();

        $response = $action->handle(new ActionFields(collect(), collect()), collect([$this->contest]));

        $this->assertArrayHasKey('visit', $response);
        $this->assertSame(1, Contest::where('name', 'Postani Donavski umetnik 2026')->count());
    }

    public function test_a_name_without_a_year_gets_the_new_year_appended(): void
    {
        $this->contest->name = 'Danube Art Master';

        $this->assertSame('Danube Art Master 2026', DuplicateContestForNewYear::nextYearName($this->contest));
    }
}
