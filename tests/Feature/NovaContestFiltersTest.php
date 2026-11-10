<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Diploma as NovaDiploma;
use App\Nova\Filters\ContestFilter;
use App\Nova\Filters\ContestYearFilter;
use App\Nova\Score as NovaScore;
use App\Nova\WorkDetails as NovaWorkDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\TestCase;

/**
 * Work Details, Diplomas and Scores can be filtered by contest and contest
 * year in Nova, so past years don't mix in.
 */
class NovaContestFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected Contest $lastYear;

    protected Contest $thisYear;

    protected Work $oldWork;

    protected Work $newWork;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');

        $this->team = Team::factory()->create(['link' => 'si']);

        $this->actingAs(User::factory()->create([
            'role' => 'superadmin',
            'current_team_id' => $this->team->id,
        ]));

        // Same name both years, as when a contest is duplicated for a new year
        $this->lastYear = $this->contest('Danube Art Master', '2025-09-24');
        $this->thisYear = $this->contest('Danube Art Master', '2026-09-24');

        $this->oldWork = $this->work($this->lastYear);
        $this->newWork = $this->work($this->thisYear);
    }

    /** A Nova request as the logged-in admin. */
    protected function request(): NovaRequest
    {
        return NovaRequest::create('/')->setUserResolver(fn () => auth()->user());
    }

    protected function contest(string $name, string $start): Contest
    {
        return Contest::factory()->create([
            'name' => $name,
            'team_id' => $this->team->id,
            'start_date' => $start,
        ]);
    }

    protected function work(Contest $contest): Work
    {
        $work = Work::factory()->create(['contest_id' => $contest->id]);

        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'photo', 'age_group' => '6-10']);
        Score::factory()->create(['work_id' => $work->id]);
        Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'Diploma']);

        return $work;
    }

    /** The filters of a Nova resource, by class. */
    protected function filter(string $resource, string $class)
    {
        return collect((new $resource($resource::newModel()))->filters($this->request()))
            ->first(fn ($filter) => $filter instanceof $class);
    }

    /** Work ids left in $model's list after applying $filter with $value. */
    protected function workIdsAfter($filter, string $model, $value)
    {
        return $filter->apply($this->request(), $model::query(), $value)->pluck('work_id')->all();
    }

    public function test_each_list_has_a_contest_and_a_year_filter(): void
    {
        foreach ([NovaWorkDetails::class, NovaDiploma::class, NovaScore::class] as $resource) {
            $this->assertNotNull($this->filter($resource, ContestFilter::class), "{$resource} has no contest filter");
            $this->assertNotNull($this->filter($resource, ContestYearFilter::class), "{$resource} has no year filter");
        }
    }

    public function test_the_year_filter_keeps_only_that_years_rows(): void
    {
        $cases = [
            NovaWorkDetails::class => WorkDetails::class,
            NovaDiploma::class => Diploma::class,
            NovaScore::class => Score::class,
        ];

        foreach ($cases as $resource => $model) {
            $year = $this->filter($resource, ContestYearFilter::class);

            $this->assertSame([$this->oldWork->id], $this->workIdsAfter($year, $model, '2025'), $resource);
            $this->assertSame([$this->newWork->id], $this->workIdsAfter($year, $model, '2026'), $resource);
            $this->assertSame('2026', $year->default());
        }
    }

    public function test_the_contest_filter_keeps_only_that_contests_rows(): void
    {
        $cases = [
            NovaWorkDetails::class => WorkDetails::class,
            NovaDiploma::class => Diploma::class,
            NovaScore::class => Score::class,
        ];

        foreach ($cases as $resource => $model) {
            $contest = $this->filter($resource, ContestFilter::class);

            $this->assertSame([$this->oldWork->id], $this->workIdsAfter($contest, $model, $this->lastYear->id), $resource);
        }
    }

    public function test_same_named_contests_of_different_years_are_separate_options(): void
    {
        $this->assertSame([
            'Danube Art Master (2025)' => $this->lastYear->id,
            'Danube Art Master (2026)' => $this->thisYear->id,
        ], (new ContestFilter)->options($this->request()));
    }

    public function test_a_name_that_already_has_its_year_is_not_repeated(): void
    {
        $contest = $this->contest('Postani Donavski umetnik 2024', '2024-09-24');

        $this->assertSame('Postani Donavski umetnik 2024', ContestFilter::label($contest));
    }

    public function test_options_only_list_the_admins_team(): void
    {
        $other = Team::factory()->create(['link' => 'hu']);
        Contest::factory()->create(['name' => 'Hungarian', 'team_id' => $other->id, 'start_date' => '2023-09-01']);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'current_team_id' => $this->team->id]));

        $this->assertNotContains('Hungarian (2023)', array_keys((new ContestFilter)->options($this->request())));
        $this->assertSame(['2026' => '2026', '2025' => '2025'], (new ContestYearFilter)->options($this->request()));
    }
}
