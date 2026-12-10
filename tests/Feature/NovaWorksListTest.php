<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Filters\PossibleDuplicatesFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RequiresNovaAdmin;
use Tests\TestCase;

/**
 * The Works list in Nova: participant details and email inline (#42), search
 * over them and the usual filters (#44), the Top 3 lens (#45) and the
 * possible duplicates filter (#48).
 */
class NovaWorksListTest extends TestCase
{
    use RefreshDatabase, RequiresNovaAdmin;

    protected User $admin;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');

        $team = Team::factory()->create(['link' => 'ro']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $team->id]);
        $this->contest = Contest::factory()->create([
            'team_id' => $team->id,
            'start_date' => '2026-09-01',
            'end_date' => '2026-10-01',
            'jury_date' => '2026-10-10',
            'ceremony_date' => '2026-11-01',
        ]);
    }

    protected function work(string $title, array $details = [], array $attributes = [], ?User $owner = null): Work
    {
        $owner ??= User::factory()->create(['current_team_id' => $this->contest->team_id]);
        $work = Work::factory()->create($attributes + [
            'contest_id' => $this->contest->id,
            'user_id' => $owner->id,
            'name' => $title,
            'rank' => 9,
            'award_rank' => null,
        ]);
        WorkDetails::create($details + [
            'work_id' => $work->id,
            'full_name' => "{$title} Author",
            'city' => 'Galati',
            'type' => 'img',
            'age_group' => '6-11',
        ]);

        return $work;
    }

    /** Ids on the Works list for these query parameters. */
    protected function ids(array $query = [], string $path = '/nova-api/works'): array
    {
        return collect($this->actingAs($this->admin)->getJson($path.'?'.http_build_query($query + ['perPage' => 100]))
            ->assertOk()
            ->json('resources'))
            ->map(fn ($resource) => $resource['id']['value'])
            ->sort()->values()->all();
    }

    protected function filter(string $key, string $value): array
    {
        return ['filters' => base64_encode(json_encode([[$key => $value]]))];
    }

    public function test_the_list_shows_the_participant_and_their_email(): void
    {
        $owner = User::factory()->create(['current_team_id' => $this->contest->team_id, 'email' => 'ana@example.com']);
        $work = $this->work('River', ['full_name' => 'Ana Pop', 'type' => 'video'], [], $owner);

        $fields = collect($this->actingAs($this->admin)->getJson('/nova-api/works')->json('resources.0.fields'))
            ->pluck('value', 'name');

        $this->assertSame('Ana Pop', $fields['Participant']);
        $this->assertStringContainsString('ana@example.com', $fields['Email']);
        $this->assertSame('Video', $fields['Category']);
        $this->assertSame($work->id, $this->ids()[0]);
    }

    public function test_search_finds_works_by_participant_school_and_email(): void
    {
        $owner = User::factory()->create(['current_team_id' => $this->contest->team_id, 'email' => 'teacher@school.ro']);
        $byName = $this->work('River', ['full_name' => 'Ioana Marinescu']);
        $bySchool = $this->work('Lake', ['school' => 'Liceul Dunarea']);
        $byEmail = $this->work('Sea', [], [], $owner);
        $this->work('Other');

        $this->assertSame([$byName->id], $this->ids(['search' => 'Marinescu']));
        $this->assertSame([$bySchool->id], $this->ids(['search' => 'Dunarea']));
        $this->assertSame([$byEmail->id], $this->ids(['search' => 'teacher@school']));
    }

    public function test_award_and_scoring_filters(): void
    {
        $gold = $this->work('Gold', [], ['award_rank' => 1]);
        $bronze = $this->work('Bronze', [], ['award_rank' => 3]);
        $finalized = $this->work('Finalized');
        $open = $this->work('Open');
        Score::factory()->create(['work_id' => $finalized->id, 'is_finalized' => true]);
        Score::factory()->create(['work_id' => $open->id, 'is_finalized' => false]);

        $this->assertSame([$gold->id], $this->ids($this->filter('award', '1')));
        $this->assertSame([$gold->id, $bronze->id], $this->ids($this->filter('award', 'any')));
        $this->assertSame([$finalized->id], $this->ids($this->filter('scoring', 'finalized')));
        $this->assertSame([$open->id], $this->ids($this->filter('scoring', 'open')));
        $this->assertSame([$gold->id, $bronze->id], $this->ids($this->filter('scoring', 'none')));
    }

    public function test_possible_duplicates_filter(): void
    {
        $owner = User::factory()->create(['current_team_id' => $this->contest->team_id]);
        $first = $this->work('My river', [], [], $owner);
        $repeat = $this->work(' my River', [], [], $owner);
        $otherTitle = $this->work('My lake', [], [], $owner);
        $this->work('My river'); // another participant

        $filter = PossibleDuplicatesFilter::class;

        $this->assertSame([$first->id, $repeat->id], $this->ids($this->filter($filter, 'title')));
        $this->assertSame([$first->id, $repeat->id, $otherTitle->id], $this->ids($this->filter($filter, 'participant')));
    }

    public function test_the_top_three_lens_lists_ranks_one_to_three_of_ranked_contests(): void
    {
        $first = $this->work('First', [], ['rank' => 1, 'total_score' => 30]);
        $tied = $this->work('Tied', [], ['rank' => 1, 'total_score' => 30]);
        $third = $this->work('Third', ['type' => 'video'], ['rank' => 3, 'total_score' => 20]);
        $this->work('Fourth', [], ['rank' => 4, 'total_score' => 10]);
        Diploma::create(['contest_id' => $this->contest->id, 'work_id' => $first->id, 'user_id' => $first->user_id, 'description' => '']);

        // An unranked contest: every work still has the default rank 1
        $unranked = Contest::factory()->create(['team_id' => $this->contest->team_id, 'start_date' => '2026-09-01']);
        Work::factory()->create(['contest_id' => $unranked->id, 'rank' => 1, 'total_score' => 3]);

        $this->assertSame([$first->id, $tied->id, $third->id], $this->ids([], '/nova-api/works/lens/top-three'));
    }

    public function test_the_other_lists_search_and_filter_too(): void
    {
        $owner = User::factory()->create(['role' => 'contestant', 'current_team_id' => $this->contest->team_id, 'email' => 'ana@example.com']);
        $work = $this->work('River', ['type' => 'video', 'country' => 'Romania'], [], $owner);
        $other = $this->work('Lake');
        $judge = User::factory()->create(['role' => 'judge', 'current_team_id' => $this->contest->team_id]);
        $score = Score::factory()->create(['work_id' => $work->id, 'user_id' => $judge->id, 'is_finalized' => false]);
        Score::factory()->create(['work_id' => $other->id, 'is_finalized' => true]);

        $details = WorkDetails::where('work_id', $work->id)->value('id');
        $this->assertSame([$details], $this->ids(['search' => 'ana@example'], '/nova-api/work-details'));
        $this->assertSame([$details], $this->ids($this->filter('work_details_type', 'video'), '/nova-api/work-details'));
        $this->assertSame([$details], $this->ids($this->filter('work_details_country', 'Romania'), '/nova-api/work-details'));

        $this->assertSame([$score->id], $this->ids($this->filter('judge', (string) $judge->id), '/nova-api/scores'));
        $this->assertSame([$score->id], $this->ids($this->filter('finalized', '0'), '/nova-api/scores'));

        $this->assertContains($judge->id, $this->ids($this->filter('role', 'judge'), '/nova-api/users'));
        $this->assertNotContains($owner->id, $this->ids($this->filter('role', 'judge'), '/nova-api/users'));

        $old = Contest::factory()->create(['team_id' => $this->contest->team_id, 'start_date' => '2025-09-01']);
        $this->assertSame([$old->id], $this->ids($this->filter('contest_year', '2025'), '/nova-api/contests'));
    }

    public function test_the_video_filter_lists_videos_that_will_not_play(): void
    {
        $plays = $this->work('Plays', [], ['video_url' => 'https://vimeo.com/1', 'video_status' => 'ok']);
        $private = $this->work('Private', [], ['video_url' => 'https://drive.google.com/file/d/x', 'video_status' => 'private']);
        $tooLong = $this->work('Long', [], ['video_url' => 'https://vimeo.com/2', 'video_status' => 'too_long']);
        $unverified = $this->work('Unknown', [], ['video_url' => 'https://vimeo.com/3', 'video_status' => 'unverified']);
        $this->work('Image');

        $this->assertSame([$private->id, $tooLong->id], $this->ids($this->filter('video', 'problems')));
        $this->assertSame([$unverified->id], $this->ids($this->filter('video', 'unverified')));
        $this->assertSame([$plays->id], $this->ids($this->filter('video', 'ok')));
    }

    public function test_the_list_shows_whether_a_video_plays(): void
    {
        $this->work('Private', [], ['video_url' => 'https://drive.google.com/file/d/x', 'video_status' => 'private']);

        $fields = collect($this->actingAs($this->admin)->getJson('/nova-api/works')->assertOk()->json('resources.0.fields'))
            ->keyBy('name');

        $this->assertSame('Private', $fields['Video']['label']);
    }
}
