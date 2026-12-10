<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Works\Pages\EditWork;
use App\Filament\Resources\Works\Pages\ListWorks;
use App\Filament\Resources\Works\Pages\ViewWork;
use App\Filament\Resources\Works\RelationManagers\ScoresRelationManager;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * Works in the Filament admin: one place for the work and its participant
 * (#42), Nova's search and filters (#44, #45, #48, 6b), the exports (#25,
 * #43), and each country's own works plus its international copies (#22).
 */
class WorkResourceTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    protected Contest $contest;

    protected Contest $lastYear;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-10 12:00:00'));
        Http::preventStrayRequests();

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
        $this->contest = $this->contest($this->romania, '2026');
        $this->lastYear = $this->contest($this->romania, '2025');
    }

    protected function contest(Team $team, string $year): Contest
    {
        return Contest::factory()->create([
            'team_id' => $team->id,
            'name' => "DAM {$team->name} {$year}",
            'start_date' => "{$year}-09-01", 'end_date' => "{$year}-10-14",
            'jury_date' => "{$year}-10-20", 'ceremony_date' => "{$year}-11-07",
        ]);
    }

    protected function work(string $title, ?Contest $contest = null, array $details = [], array $attributes = []): Work
    {
        $contest ??= $this->contest;
        $owner = User::factory()->create(['current_team_id' => $contest->team_id, 'email' => strtolower($title).'@example.com']);
        $work = Work::factory()->create($attributes + [
            'contest_id' => $contest->id, 'user_id' => $owner->id, 'name' => $title,
            'video_url' => null, 'file_path' => null, 'rank' => 9,
        ]);
        WorkDetails::create($details + [
            'work_id' => $work->id, 'full_name' => "{$title} Author", 'city' => 'Galati', 'type' => 'img', 'age_group' => '6-11',
        ]);

        return $work;
    }

    protected function list(): Testable
    {
        $this->actingInAdmin($this->admin, $this->romania);

        return Livewire::test(ListWorks::class);
    }

    // ------------------------------------------------------------ pages

    public function test_the_pages_open_for_the_works_country_only(): void
    {
        $work = $this->work('River', null, ['school' => 'Liceul Dunarea']);
        $foreign = $this->work('Tisza', $this->contest($this->hungary, '2026'));
        $this->actingAs($this->admin);

        $this->get('/manage/ro/works')->assertOk()->assertSee('River')->assertDontSee('Tisza');
        $this->get("/manage/ro/works/{$work->id}")->assertOk()->assertSee('Liceul Dunarea')->assertSee('river@example.com');
        $this->get("/manage/ro/works/{$work->id}/edit")->assertOk();
        $this->get("/manage/ro/works/{$foreign->id}")->assertNotFound();
    }

    public function test_a_national_admin_sees_their_international_copies_read_only(): void
    {
        $en = Team::factory()->create(['link' => 'en', 'name' => 'International']);
        $original = $this->work('River');
        $copy = $this->work('River copy', $this->contest($en, '2026'), [], ['source_work_id' => $original->id]);
        $this->actingAs($this->admin);

        $this->get("/manage/ro/works/{$copy->id}")->assertOk();
        $this->get("/manage/ro/works/{$copy->id}/edit")->assertForbidden();
    }

    public function test_a_superadmin_sees_the_works_of_the_country_in_the_url(): void
    {
        $ro = $this->work('River');
        $hu = $this->work('Tisza', $this->contest($this->hungary, '2026'));
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($super, $this->hungary);

        Livewire::test(ListWorks::class)->assertCanSeeTableRecords([$hu])->assertCanNotSeeTableRecords([$ro]);
    }

    // ------------------------------------------------------------ list

    public function test_the_list_opens_on_the_latest_contest_so_years_never_mix(): void
    {
        $now = $this->work('River');
        $old = $this->work('Old', $this->lastYear);

        $this->list()
            ->assertCanSeeTableRecords([$now])
            ->assertCanNotSeeTableRecords([$old])
            ->filterTable('contest', $this->lastYear->id)
            ->assertCanSeeTableRecords([$old])
            ->assertCanNotSeeTableRecords([$now]);
    }

    public function test_search_finds_works_by_participant_school_and_email(): void
    {
        $byName = $this->work('River', null, ['full_name' => 'Ioana Marinescu']);
        $bySchool = $this->work('Lake', null, ['school' => 'Liceul Dunarea']);
        $byEmail = $this->work('Sea');
        $other = $this->work('Hill');

        $this->list()->searchTable('Marinescu')->assertCanSeeTableRecords([$byName])->assertCanNotSeeTableRecords([$bySchool, $other]);
        $this->list()->searchTable('Dunarea')->assertCanSeeTableRecords([$bySchool])->assertCanNotSeeTableRecords([$byName]);
        $this->list()->searchTable('sea@example')->assertCanSeeTableRecords([$byEmail])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_filters_award_scoring_duplicates_and_video(): void
    {
        $first = $this->work('First', null, [], ['award_rank' => 1]);
        $unscored = $this->work('Unscored');
        $open = $this->work('Open');
        Score::factory()->create(['work_id' => $open->id]);
        $dupe = $this->work('Twin');
        Work::factory()->create(['contest_id' => $this->contest->id, 'user_id' => $dupe->user_id, 'name' => 'twin ']);
        $private = $this->work('Film', null, [], ['video_url' => 'https://drive.google.com/file/d/x', 'video_status' => 'private']);

        $this->list()->filterTable('award', '1')->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$unscored]);
        $this->list()->filterTable('scoring', 'open')->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$unscored]);
        $this->list()->filterTable('duplicates', 'title')->assertCanSeeTableRecords([$dupe])->assertCanNotSeeTableRecords([$first]);
        $this->list()->filterTable('video', 'problems')->assertCanSeeTableRecords([$private])->assertCanNotSeeTableRecords([$first]);
    }

    public function test_the_top_3_tab_lists_ranks_1_to_3_of_ranked_contests(): void
    {
        $first = $this->work('First', null, [], ['rank' => 1, 'total_score' => 30]);
        $fourth = $this->work('Fourth', null, [], ['rank' => 4, 'total_score' => 5]);
        Diploma::create(['user_id' => $first->user_id, 'contest_id' => $this->contest->id, 'work_id' => $first->id, 'description' => 'D']);

        $this->list()->set('activeTab', 'top3')
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$fourth]);
    }

    // ------------------------------------------------------------ edit

    public function test_the_work_and_its_participant_are_edited_together(): void
    {
        $work = $this->work('River');
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(EditWork::class, ['record' => $work->getRouteKey()])
            ->fillForm(['name' => 'River at dawn', 'title_en' => 'River', 'description_en' => 'Painted', 'details.school' => 'Liceul Dunarea'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('River at dawn', $work->fresh()->name);
        $this->assertSame('Liceul Dunarea', $work->details()->first()->school);
    }

    public function test_a_changed_video_link_is_checked_and_shown(): void
    {
        $work = $this->work('Film');
        Http::fake(['vimeo.com/api/oembed.json*' => Http::response(['duration' => 30])]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(EditWork::class, ['record' => $work->getRouteKey()])
            ->fillForm(['title_en' => 'Film', 'description_en' => 'x', 'video_url' => 'https://vimeo.com/111111'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('ok', $work->fresh()->video_status);
        $this->assertSame(30, $work->fresh()->video_duration);
    }

    // ------------------------------------------------------------ exports

    public function test_export_to_excel_downloads_the_selected_works(): void
    {
        $work = $this->work('River');

        $this->list()
            ->callTableBulkAction('exportExcel', [$work])
            ->assertFileDownloaded();
    }

    public function test_exports_are_for_organizers_and_up(): void
    {
        $this->work('River');
        $judge = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($judge, $this->romania);

        Livewire::test(ListWorks::class)->assertTableBulkActionVisible('exportExcel')->assertTableBulkActionVisible('downloadZip');
    }

    // ------------------------------------------------------------ scores

    public function test_admins_can_reopen_a_finalized_score_organizers_cannot(): void
    {
        $work = $this->work('River');
        $score = Score::factory()->create(['work_id' => $work->id]);
        $score->forceFill(['is_finalized' => true])->saveQuietly();

        $this->actingInAdmin($this->admin, $this->romania);
        Livewire::test(ScoresRelationManager::class, ['ownerRecord' => $work, 'pageClass' => ViewWork::class])
            ->callTableAction('reopen', $score)
            ->assertNotified('Score reopened');
        $this->assertFalse((bool) $score->fresh()->is_finalized);

        $score->forceFill(['is_finalized' => true])->saveQuietly();
        $organizer = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($organizer, $this->romania);
        Livewire::test(ScoresRelationManager::class, ['ownerRecord' => $work, 'pageClass' => ViewWork::class])
            ->assertTableActionHidden('reopen', $score)
            ->assertTableActionHidden('edit', $score);
    }

    public function test_an_edited_score_keeps_its_total_in_step(): void
    {
        $work = $this->work('River');
        $score = Score::factory()->create(['work_id' => $work->id]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ScoresRelationManager::class, ['ownerRecord' => $work, 'pageClass' => ViewWork::class])
            ->callTableAction('edit', $score, ['creativity_score' => 7, 'link_score' => 8, 'aesthetic_score' => 9])
            ->assertHasNoTableActionErrors();

        $this->assertSame(24, (int) $score->fresh()->total_score);
    }
}
