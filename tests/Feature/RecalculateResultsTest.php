<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Actions\RecalculateResults;
use App\Nova\Contest as NovaContest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\TestCase;

/**
 * Nova's "Recalculate results" ranks a contest like contest:update-results,
 * once judging is over and until its winners are sent to the international
 * contest.
 */
class RecalculateResultsTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $admin;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-10 12:00:00'));

        $this->team = Team::factory()->create(['link' => 'ro']);
        $this->admin = $this->user('admin');
        $this->contest = $this->contestEndingOn('2026-11-07');
    }

    protected function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'current_team_id' => $this->team->id]);
    }

    protected function contestEndingOn(string $ceremony, ?Team $team = null): Contest
    {
        return Contest::factory()->create([
            'team_id' => ($team ?? $this->team)->id,
            'start_date' => '2026-09-01',
            'end_date' => '2026-10-14',
            'jury_date' => '2026-10-20',
            'ceremony_date' => $ceremony,
            'description' => 'For taking part',
        ]);
    }

    /** A photo work for 6-10 year olds, scored $total by one judge. */
    protected function work(int $total, ?Contest $contest = null, bool $finalized = true): Work
    {
        $work = Work::factory()->create(['contest_id' => ($contest ?? $this->contest)->id]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'photo', 'age_group' => '6-10']);

        $score = Score::factory()->create([
            'work_id' => $work->id,
            'creativity_score' => $total,
            'link_score' => 0,
            'aesthetic_score' => 0,
        ]);
        $score->forceFill(['is_finalized' => $finalized])->saveQuietly();

        return $work;
    }

    protected function action(?User $as = null, ?Contest $contest = null): array
    {
        $as ??= $this->admin;
        $this->actingAs($as);

        $request = NovaRequest::create('/')->setUserResolver(fn () => $as);
        $action = collect((new NovaContest($contest ?? $this->contest))->actions($request))
            ->first(fn ($action) => $action instanceof RecalculateResults);

        return [$action, $request];
    }

    protected function shown(?User $as = null, ?Contest $contest = null): bool
    {
        [$action, $request] = $this->action($as, $contest);

        return $action->authorizedToSee($request);
    }

    protected function recalculate(?Contest $contest = null)
    {
        $this->actingAs($this->admin);

        return (new RecalculateResults)->handle(new ActionFields(collect(), collect()), collect([$contest ?? $this->contest]));
    }

    public function test_it_ranks_with_ties_and_gives_every_work_a_diploma(): void
    {
        $first = $this->work(9);
        $tied = $this->work(9);
        $third = $this->work(5);

        $response = $this->recalculate();

        $this->assertSame('Recalculated the ranks and diplomas of 3 works.', $response['message']);
        $this->assertSame([1, 1, 3], [$first->fresh()->rank, $tied->fresh()->rank, $third->fresh()->rank]);
        $this->assertSame(3, Diploma::where('contest_id', $this->contest->id)->count());
    }

    public function test_it_gives_the_same_result_as_the_command(): void
    {
        $works = collect([7, 9, 9, 2])->map(fn ($total) => $this->work($total));

        $this->recalculate();
        $fromAction = $works->map(fn ($work) => [$work->fresh()->rank, $work->fresh()->total_score]);

        Work::query()->update(['rank' => 99, 'total_score' => 0]);
        $this->artisan('contest:update-results', ['--contest' => $this->contest->id])->assertSuccessful();

        $this->assertEquals($fromAction, $works->map(fn ($work) => [$work->fresh()->rank, $work->fresh()->total_score]));
    }

    public function test_running_it_again_does_not_duplicate_diplomas_even_after_a_description_change(): void
    {
        $work = $this->work(9);

        $this->recalculate();
        $this->contest->update(['description' => 'New wording']);
        $this->recalculate();
        $this->artisan('contest:update-results', ['--contest' => $this->contest->id])->assertSuccessful();

        $diplomas = Diploma::where('work_id', $work->id)->get();
        $this->assertCount(1, $diplomas);
        $this->assertSame('New wording', $diplomas->first()->description);
    }

    public function test_it_is_shown_to_admins_after_the_ceremony(): void
    {
        $this->work(9);

        $this->assertTrue($this->shown());
        $this->assertTrue($this->shown($this->user('superadmin')));
    }

    public function test_it_is_shown_on_the_ceremony_day(): void
    {
        $today = $this->contestEndingOn('2026-11-10');
        $this->work(9, $today);

        $this->assertTrue($this->shown(contest: $today));
    }

    public function test_it_is_hidden_before_the_ceremony(): void
    {
        $judging = $this->contestEndingOn('2026-11-11');
        $this->work(9, $judging);

        $this->assertFalse($this->shown(contest: $judging));
    }

    public function test_it_is_hidden_without_scores(): void
    {
        Work::factory()->create(['contest_id' => $this->contest->id]);

        $this->assertFalse($this->shown());
    }

    public function test_it_is_hidden_from_non_admins(): void
    {
        $this->work(9);

        $this->assertFalse($this->shown($this->user('organizer')));
        $this->assertFalse($this->shown($this->user('judge')));
    }

    public function test_it_is_hidden_and_refused_once_winners_were_sent_on(): void
    {
        $winner = $this->work(9);
        $en = $this->contestEndingOn('2026-12-01', Team::factory()->create(['link' => 'en']));
        Work::factory()->create(['contest_id' => $en->id, 'source_work_id' => $winner->id]);

        $this->assertFalse($this->shown());
        $this->assertArrayHasKey('danger', $this->recalculate());
    }

    public function test_the_international_contest_can_be_recalculated_too(): void
    {
        $enTeam = Team::factory()->create(['link' => 'en']);
        $en = $this->contestEndingOn('2026-11-08', $enTeam);
        $this->work(9, $en);

        $superadmin = $this->user('superadmin');

        $this->assertTrue($this->shown($superadmin, $en));
    }

    public function test_the_confirmation_counts_scores_not_finalized(): void
    {
        $this->work(9, finalized: false);
        $this->work(5, finalized: false);
        $this->work(3);

        [$action] = $this->action();

        $this->assertStringContainsString('2 scores are not finalized yet', $action->jsonSerialize()['confirmText']);
        $this->assertStringNotContainsString('not finalized', RecalculateResults::confirmTextFor(0));
    }
}
