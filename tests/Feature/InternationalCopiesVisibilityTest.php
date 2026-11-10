<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Actions\SendToInternationalContest;
use App\Nova\Filters\SentFromContestFilter;
use App\Nova\Work as NovaWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Filters\FilterDecoder;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\TestCase;

/**
 * National admins see the international (EN) copies of their own team's
 * works, read-only, and nothing else of the EN contest.
 */
class InternationalCopiesVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected Team $en;

    protected Contest $international;

    protected Work $romanianWork;

    protected Work $romanianCopy;

    protected Work $hungarianCopy;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);
        $this->en = Team::factory()->create(['link' => 'en']);

        $roContest = Contest::factory()->create(['team_id' => $this->romania->id]);
        $huContest = Contest::factory()->create(['team_id' => $this->hungary->id]);
        $this->international = Contest::factory()->create(['team_id' => $this->en->id]);

        $this->romanianWork = $this->work($roContest);
        $this->romanianCopy = $this->work($this->international, $this->romanianWork);
        $this->hungarianCopy = $this->work($this->international, $this->work($huContest));
    }

    /** A work with details, a judge's score and a diploma; a copy when $source is given. */
    protected function work(Contest $contest, ?Work $source = null): Work
    {
        $work = Work::factory()->create([
            'contest_id' => $contest->id,
            'source_work_id' => $source?->id,
            'user_id' => $source?->user_id ?? User::factory()->create(['role' => 'contestant'])->id,
        ]);

        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'photo', 'age_group' => '6-10']);
        Score::factory()->create(['work_id' => $work->id]);
        Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'Diploma']);

        return $work;
    }

    protected function actingAsUser(string $role, Team $team): User
    {
        $user = User::factory()->create(['role' => $role, 'current_team_id' => $team->id]);
        $this->actingAs($user);

        return $user;
    }

    protected function novaIndexIds(User $user): array
    {
        $request = NovaRequest::create('/')->setUserResolver(fn () => $user);

        return NovaWork::indexQuery($request, Work::query())->orderBy('id')->pluck('id')->all();
    }

    public function test_a_national_admin_sees_their_teams_international_copies(): void
    {
        $admin = $this->actingAsUser('admin', $this->romania);

        $this->assertSame(
            [$this->romanianWork->id, $this->romanianCopy->id],
            $this->novaIndexIds($admin)
        );

        // ...with their category and age group, and the EN contest's name
        $copy = Work::with(['details', 'contest' => fn ($q) => $q->withoutGlobalScopes()])->find($this->romanianCopy->id);
        $this->assertNotNull($copy->details);
        $this->assertSame($this->international->name, $copy->contest->name);
    }

    public function test_the_sent_from_filter_shows_the_copies_to_the_national_admin(): void
    {
        $admin = $this->actingAsUser('admin', $this->romania);

        $filters = (new FilterDecoder(
            SendToInternationalContest::sentFromFilter($this->romanianWork->contest_id),
            [new SentFromContestFilter]
        ))->filters();

        $request = NovaRequest::create('/')->setUserResolver(fn () => $admin);
        $shown = $filters->first()->__invoke($request, NovaWork::indexQuery($request, Work::query()))->pluck('id')->all();

        $this->assertSame([$this->romanianCopy->id], $shown);
    }

    public function test_a_national_admin_sees_nothing_else_of_the_international_contest(): void
    {
        $this->actingAsUser('admin', $this->romania);

        $this->assertNull(Work::find($this->hungarianCopy->id), "other countries' EN works stay hidden");
        $this->assertNull(Contest::find($this->international->id), 'the EN contest itself stays hidden');
        $this->assertSame(0, Score::whereIn('work_id', [$this->romanianCopy->id, $this->hungarianCopy->id])->count(), 'EN scores stay hidden');
        $this->assertSame(0, Diploma::where('contest_id', $this->international->id)->count(), 'EN diplomas stay hidden');
    }

    public function test_a_national_admin_cannot_change_the_copies(): void
    {
        $admin = $this->actingAsUser('admin', $this->romania);
        $copy = Work::find($this->romanianCopy->id);

        $this->assertTrue($admin->can('view', $copy));
        foreach (['update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse($admin->can($ability, $copy), "admin could {$ability} the copy");
            $this->assertTrue($admin->can($ability, Work::find($this->romanianWork->id)), "admin could not {$ability} their own work");
        }
    }

    public function test_the_contest_link_is_not_clickable_for_the_copy(): void
    {
        $admin = $this->actingAsUser('admin', $this->romania);
        $request = NovaRequest::create('/')->setUserResolver(fn () => $admin);

        $contestField = function (Work $work) use ($request) {
            $work->setRelation('contest', Contest::withoutGlobalScopes()->find($work->contest_id));

            return collect((new NovaWork($work))->fields($request))->first(fn ($field) => $field->attribute === 'contest');
        };

        $this->assertFalse($contestField(Work::find($this->romanianCopy->id))->viewable);
        $this->assertTrue($contestField(Work::find($this->romanianWork->id))->viewable);
    }

    public function test_the_en_admin_and_superadmin_see_everything_as_before(): void
    {
        $enAdmin = $this->actingAsUser('admin', $this->en);
        $this->assertSame([$this->romanianCopy->id, $this->hungarianCopy->id], $this->novaIndexIds($enAdmin));
        $this->assertTrue($enAdmin->can('update', Work::find($this->romanianCopy->id)));

        $superadmin = $this->actingAsUser('superadmin', $this->romania);
        $this->assertCount(4, $this->novaIndexIds($superadmin));
        $this->assertTrue($superadmin->can('delete', Work::find($this->hungarianCopy->id)));
    }

    public function test_a_participant_does_not_see_their_work_twice(): void
    {
        $owner = User::find($this->romanianWork->user_id);
        $owner->forceFill(['current_team_id' => $this->romania->id])->save();

        $this->actingAs($owner)
            ->getJson('/api/user/artworks')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->romanianWork->id);
    }

    public function test_an_admin_can_bulk_update_works(): void
    {
        // On MySQL a scope with a subquery on `works` itself breaks UPDATE (error 1093)
        $this->actingAsUser('admin', $this->romania);

        $updated = Work::whereKey([$this->romanianWork->id, $this->romanianCopy->id, $this->hungarianCopy->id])
            ->update(['view_on_front' => 1]);

        $this->assertSame(2, $updated, 'only the works the admin can see');
    }
}
