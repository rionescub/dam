<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Contests\Pages\CreateContest;
use App\Filament\Resources\Contests\Pages\EditContest;
use App\Filament\Resources\Contests\Pages\ListContests;
use App\Filament\Resources\Contests\Pages\ViewContest;
use App\Filament\Resources\Contests\RelationManagers\JudgesRelationManager;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Services\ContestResultsCalculator;
use Filament\Actions\Action;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * Contests in the Filament admin: each country sees only its own, the
 * contest page shows where the contest is, and the contest actions of Nova
 * (Recalculate results, Send winners, Duplicate for new year) work here too,
 * greyed out with the reason when they can't run.
 */
class ContestResourceTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    protected Contest $contest;

    protected Contest $hungarian;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-10 12:00:00'));

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);

        $this->contest = $this->contest($this->romania, ['name' => 'DAM Romania 2026']);
        $this->hungarian = $this->contest($this->hungary, ['name' => 'DAM Hungary 2026']);
    }

    protected function contest(Team $team, array $attributes = []): Contest
    {
        return Contest::factory()->create($attributes + [
            'team_id' => $team->id,
            'start_date' => '2026-09-01 00:00:00',
            'end_date' => '2026-10-14 00:00:00',
            'jury_date' => '2026-10-20 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
            'description' => 'For taking part',
        ]);
    }

    protected function scoredWork(Contest $contest, int $total = 20): Work
    {
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'img', 'age_group' => '6-11']);
        Score::factory()->create(['work_id' => $work->id, 'creativity_score' => $total, 'link_score' => 0, 'aesthetic_score' => 0]);

        return $work;
    }

    // ------------------------------------------------------------ pages

    public function test_the_pages_open_for_the_contests_country_only(): void
    {
        $this->actingAs($this->admin);

        $this->get('/manage/ro/contests')->assertOk()->assertSee('DAM Romania 2026')->assertDontSee('DAM Hungary 2026');
        $this->get("/manage/ro/contests/{$this->contest->id}")->assertOk()->assertSee('Checklist');
        $this->get("/manage/ro/contests/{$this->contest->id}/edit")->assertOk();
        $this->get("/manage/ro/contests/{$this->hungarian->id}")->assertNotFound();
        $this->get("/manage/ro/contests/{$this->hungarian->id}/edit")->assertNotFound();
    }

    public function test_a_superadmin_sees_the_contests_of_the_country_in_the_url(): void
    {
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($super, $this->hungary);

        Livewire::test(ListContests::class)
            ->assertCanSeeTableRecords([$this->hungarian])
            ->assertCanNotSeeTableRecords([$this->contest]);
    }

    public function test_the_contest_page_says_where_the_contest_is_and_what_is_missing(): void
    {
        $this->actingAs($this->admin);

        $this->get("/manage/ro/contests/{$this->contest->id}")
            ->assertOk()
            ->assertSee('Calculating results')     // ceremony passed, not ranked yet
            ->assertSee('Judges assigned')
            ->assertSee('Add judges in the Judges tab below.');
    }

    // ------------------------------------------------------------ create / edit

    public function test_a_new_contest_belongs_to_the_country_in_the_url_and_its_creator(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(CreateContest::class)
            ->fillForm([
                'name' => 'DAM Romania 2027',
                'phase' => 'national',
                'description' => 'About',
                'rules' => 'Rules',
                'start_date' => '2027-09-01 00:00',
                'end_date' => '2027-10-14 00:00',
                'jury_date' => '2027-10-20 00:00',
                'ceremony_date' => '2027-11-07 00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Contest::withoutGlobalScopes()->where('name', 'DAM Romania 2027')->sole();
        $this->assertSame($this->romania->id, $created->team_id);
        $this->assertSame($this->admin->id, $created->user_id);
    }

    public function test_dates_must_be_in_order(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(CreateContest::class)
            ->fillForm([
                'name' => 'Bad dates', 'phase' => 'national', 'description' => 'a', 'rules' => 'b',
                'start_date' => '2027-09-01 00:00', 'end_date' => '2027-08-01 00:00',
                'jury_date' => '2027-07-01 00:00', 'ceremony_date' => '2027-06-01 00:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['end_date' => 'after', 'jury_date' => 'after', 'ceremony_date' => 'after']);
    }

    public function test_a_contest_with_works_cannot_be_moved_to_another_year(): void
    {
        Work::factory()->create(['contest_id' => $this->contest->id]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(EditContest::class, ['record' => $this->contest->getRouteKey()])
            ->fillForm(['start_date' => '2027-09-01 00:00', 'end_date' => '2027-10-14 00:00', 'jury_date' => '2027-10-20 00:00', 'ceremony_date' => '2027-11-07 00:00'])
            ->call('save')
            ->assertHasFormErrors(['start_date']);
    }

    // ------------------------------------------------------------ actions

    public function test_recalculate_is_admin_only_and_greyed_out_with_the_reason(): void
    {
        $organizer = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($organizer, $this->romania);
        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->assertActionHidden('recalculateResults');

        $this->actingInAdmin($this->admin, $this->romania);
        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->assertActionVisible('recalculateResults')
            ->assertActionDisabled('recalculateResults')
            ->assertActionExists('recalculateResults', fn (Action $action) => $action->getTooltip() === 'No scores yet: the judges haven\'t scored any work.');
    }

    public function test_recalculate_ranks_the_contest_and_makes_its_diplomas(): void
    {
        $first = $this->scoredWork($this->contest, 25);
        $second = $this->scoredWork($this->contest, 10);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->assertActionEnabled('recalculateResults')
            ->callAction('recalculateResults')
            ->assertNotified('Results recalculated');

        $this->assertSame(1, $first->fresh()->rank);
        $this->assertSame(2, $second->fresh()->rank);
        $this->assertSame(2, Diploma::withoutGlobalScopes()->where('contest_id', $this->contest->id)->count());
    }

    public function test_send_winners_says_why_it_cannot_run(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->assertActionDisabled('sendWinners')
            ->assertActionExists('sendWinners', fn (Action $action) => $action->getTooltip() === 'There is no open international contest to send to.');
    }

    public function test_send_winners_copies_first_places_into_the_international_contest(): void
    {
        $en = Team::factory()->create(['link' => 'en', 'name' => 'International']);
        $international = $this->contest($en, [
            'name' => 'DAM International 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-12-01',
            'jury_date' => '2026-12-05', 'ceremony_date' => '2026-12-20',
        ]);
        $winner = $this->scoredWork($this->contest, 25);
        $this->scoredWork($this->contest, 10);
        app(ContestResultsCalculator::class)->calculate($this->contest);

        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->assertActionEnabled('sendWinners')
            ->callAction('sendWinners')
            ->assertNotified("Sent 1 winning works to {$international->name}");

        $this->assertSame([$winner->id], Work::withoutGlobalScopes()->where('contest_id', $international->id)->pluck('source_work_id')->all());
    }

    public function test_duplicate_for_new_year_opens_the_copy(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ViewContest::class, ['record' => $this->contest->getRouteKey()])
            ->callAction('duplicateForNewYear')
            ->assertNotified('Created "DAM Romania 2027"')
            ->assertRedirect();

        $copy = Contest::withoutGlobalScopes()->where('name', 'DAM Romania 2027')->sole();
        $this->assertSame('2027-09-01', $copy->start_date->toDateString());
        $this->assertSame($this->romania->id, $copy->team_id);
        $this->assertNull($copy->results_calculated_at);
    }

    // ------------------------------------------------------------ judges

    public function test_only_this_countrys_judges_can_be_added_and_their_progress_is_shown(): void
    {
        $judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $this->romania->id, 'first_name' => 'Ana', 'last_name' => 'Judge']);
        $foreign = User::factory()->create(['role' => 'judge', 'current_team_id' => $this->hungary->id]);
        $work = $this->scoredWork($this->contest);
        Score::withoutGlobalScopes()->where('work_id', $work->id)->update(['user_id' => $judge->id]);

        $this->actingInAdmin($this->admin, $this->romania);

        $manager = Livewire::test(JudgesRelationManager::class, ['ownerRecord' => $this->contest, 'pageClass' => ViewContest::class]);

        $manager->callTableAction('attach', data: ['recordId' => $judge->id])->assertHasNoTableActionErrors();
        $this->assertTrue($this->contest->users()->whereKey($judge->id)->exists());

        $manager->callTableAction('attach', data: ['recordId' => $foreign->id])->assertHasTableActionErrors(['recordId']);
        $this->assertFalse($this->contest->users()->whereKey($foreign->id)->exists());

        $manager->assertTableColumnStateSet('scored', '1 / 1', $judge);
    }
}
