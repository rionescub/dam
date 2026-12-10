<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/teams/{link}/contest-status: the banner on a country's home page
 * ("Submissions open until ...", "Judging in progress", "Results are out").
 */
class ContestStatusApiTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15 12:00:00');
        $this->romania = Team::factory()->create(['link' => 'ro']);
        User::factory()->create(['current_team_id' => $this->romania->id]);
    }

    private function contest(array $dates, ?Team $team = null): Contest
    {
        return Contest::withoutGlobalScopes()->forceCreate(array_merge(
            Contest::factory()->raw(['name' => 'DAM 2026']),
            ['team_id' => ($team ?? $this->romania)->id],
            $dates,
        ));
    }

    private function contestStatus(string $link = 'ro')
    {
        return $this->getJson("/api/teams/{$link}/contest-status");
    }

    public function test_open_for_submissions_until_the_end_of_the_last_day(): void
    {
        $this->contest(['start_date' => '2026-09-01', 'end_date' => '2026-10-20', 'jury_date' => '2026-10-25', 'ceremony_date' => '2026-11-10']);

        $this->contestStatus()->assertOk()
            ->assertJsonPath('state', 'open')
            ->assertJsonPath('contest.name', 'DAM 2026')
            ->assertJsonPath('at', now()->setDate(2026, 10, 20)->endOfDay()->toIso8601String());
    }

    public function test_closed_until_judging_starts(): void
    {
        $this->contest(['start_date' => '2026-09-01', 'end_date' => '2026-10-10', 'jury_date' => '2026-10-20', 'ceremony_date' => '2026-11-10']);

        $this->contestStatus()->assertJsonPath('state', 'closed')
            ->assertJsonPath('at', now()->setDate(2026, 10, 20)->startOfDay()->toIso8601String());
    }

    public function test_judging_until_the_ceremony(): void
    {
        $this->contest(['start_date' => '2026-09-01', 'end_date' => '2026-10-01', 'jury_date' => '2026-10-05', 'ceremony_date' => '2026-11-10']);

        $this->contestStatus()->assertJsonPath('state', 'judging');
    }

    public function test_upcoming_contest_opens_later(): void
    {
        $this->contest(['start_date' => '2027-01-10', 'end_date' => '2027-03-01', 'jury_date' => '2027-03-05', 'ceremony_date' => '2027-04-01']);

        $this->contestStatus()->assertJsonPath('state', 'upcoming');
    }

    public function test_results_once_ranked(): void
    {
        $this->contest(['start_date' => '2026-03-01', 'end_date' => '2026-04-01', 'jury_date' => '2026-04-05', 'ceremony_date' => '2026-05-01', 'results_calculated_at' => '2026-05-01 12:00:00']);

        $this->contestStatus()->assertJsonPath('state', 'results');
    }

    public function test_nothing_to_say(): void
    {
        // Ended long ago, never ranked
        $this->contest(['start_date' => '2024-03-01', 'end_date' => '2024-04-01', 'jury_date' => '2024-04-05', 'ceremony_date' => '2024-05-01']);

        $this->contestStatus()->assertJsonPath('state', 'none')->assertJsonPath('contest', null);
    }

    public function test_only_the_countrys_own_contests_count(): void
    {
        $hungary = Team::factory()->create(['link' => 'hu']);
        $this->contest(['start_date' => '2026-09-01', 'end_date' => '2026-10-20', 'jury_date' => '2026-10-25', 'ceremony_date' => '2026-11-10'], $hungary);

        $this->contestStatus('ro')->assertJsonPath('state', 'none');
        $this->contestStatus('hu')->assertJsonPath('state', 'open');
        $this->contestStatus('xx')->assertNotFound();
    }
}
