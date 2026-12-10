<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Blogs\Pages\ListBlogs;
use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Filament\Resources\Contests\Pages\ListContests;
use App\Filament\Resources\Diplomas\Pages\ManageDiplomas;
use App\Filament\Resources\Galleries\Pages\ManageGalleries;
use App\Filament\Resources\Scores\Pages\ManageScores;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Resources\Works\Pages\ListWorks;
use App\Models\Blog;
use App\Models\Contact;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Gallery;
use App\Models\Score;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\Testimonials;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;
use Throwable;

/**
 * Nova's isolation and permission tests (NovaTeamIsolationTest,
 * NovaUserPermissionsTest, NovaContestFiltersTest) for the Filament admin:
 * a national admin can't list, open, change or delete another country's
 * records on any page, not even by typing the address (#37).
 */
class FilamentIsolationTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    /** @var array<string, array{0: class-string, 1: Model}> */
    protected array $hungarian = [];

    protected Contest $huContest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);

        $huAdmin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->hungary->id]);
        $this->actingAs($huAdmin);

        $this->huContest = $contest = Contest::factory()->create(['team_id' => $this->hungary->id, 'name' => 'DAM Hungary', 'start_date' => '2026-09-01']);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'img', 'age_group' => '6-11']);
        $score = Score::factory()->create(['work_id' => $work->id]);
        $diploma = Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'D']);
        $make = function (string $model, array $attributes) {
            $record = new $model;
            $record->forceFill($attributes + ['team_id' => $this->hungary->id])->saveQuietly();

            return $record;
        };

        $this->hungarian = [
            'contests' => [ListContests::class, $contest],
            'works' => [ListWorks::class, $work],
            'scores' => [ManageScores::class, $score],
            'diplomas' => [ManageDiplomas::class, $diploma],
            'users' => [ManageUsers::class, $huAdmin],
            'blogs' => [ListBlogs::class, $make(Blog::class, ['title' => 'Post', 'content' => 'x', 'image' => 'b.jpg', 'user_id' => $huAdmin->id])],
            'sponsors' => [ManageSponsors::class, $make(Sponsor::class, ['name' => 'Sponsor'])],
            'testimonials' => [ManageTestimonials::class, $make(Testimonials::class, ['name' => 'P', 'location' => 'C', 'rating' => 5, 'text' => 'x'])],
            'galleries' => [ManageGalleries::class, $make(Gallery::class, ['title' => 'W', 'image' => 'g.jpg', 'contestant' => 'X', 'year' => 2025])],
            'contacts' => [ManageContacts::class, $make(Contact::class, ['name' => 'N', 'email' => 'n@example.com', 'subject' => 'S', 'comments' => 'C'])],
        ];

        auth()->forgetGuards();
    }

    public function test_a_national_admin_does_not_list_another_countrys_records(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        foreach ($this->hungarian as $name => [$page, $record]) {
            Livewire::test($page)->assertCanNotSeeTableRecords([$record]);
        }
    }

    public function test_a_national_admin_cannot_open_another_countrys_records(): void
    {
        $this->actingAs($this->admin);
        $opened = [];

        foreach (['contests' => ['', '/edit'], 'works' => ['', '/edit'], 'blogs' => ['/edit']] as $name => $suffixes) {
            foreach ($suffixes as $suffix) {
                $status = $this->get("/manage/ro/{$name}/{$this->hungarian[$name][1]->getKey()}{$suffix}")->status();
                if (! in_array($status, [403, 404], true)) {
                    $opened[] = "{$name}{$suffix} ({$status})";
                }
            }
        }

        // Nor by putting the other country in the address
        foreach (['', 'contests', 'works', 'users'] as $page) {
            $status = $this->get("/manage/hu/{$page}")->status();
            if (! in_array($status, [403, 404], true)) {
                $opened[] = "hu/{$page} ({$status})";
            }
        }

        $this->assertSame([], $opened, 'Opened: '.implode(', ', $opened));
    }

    public function test_a_national_admin_cannot_change_or_delete_another_countrys_records(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);
        $changed = [];

        foreach ($this->hungarian as $name => [$page, $record]) {
            foreach (['delete', 'edit'] as $action) {
                try {
                    Livewire::test($page)->callTableAction($action, $record, $action === 'edit' ? ['name' => 'Hacked', 'title' => 'Hacked'] : []);
                } catch (Throwable) {
                    // Not found in the list: refused
                }
            }

            $fresh = $record::query()->withoutGlobalScopes()->find($record->getKey());
            if (! $fresh || (method_exists($fresh, 'trashed') && $fresh->trashed())) {
                $changed[] = "{$name} deleted";
            } elseif (in_array('Hacked', [$fresh->getAttribute('name'), $fresh->getAttribute('title')], true)) {
                $changed[] = "{$name} changed";
            }
        }

        $this->assertSame([], $changed, 'Allowed: '.implode(', ', $changed));
    }

    public function test_an_admin_cannot_make_themselves_superadmin(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->callTableAction('edit', $this->admin, ['role' => 'superadmin'])
            ->assertHasTableActionErrors(['role']);

        $this->assertSame('admin', $this->admin->fresh()->role);
    }

    public function test_contest_filters_only_offer_the_admins_country(): void
    {
        $this->actingAs($this->admin);
        $mine = Contest::factory()->create(['team_id' => $this->romania->id, 'name' => 'DAM Romania', 'start_date' => '2026-09-01']);
        $this->actingInAdmin($this->admin, $this->romania);

        foreach ([ListWorks::class, ManageScores::class, ManageDiplomas::class] as $page) {
            $options = Livewire::test($page)->instance()->getTable()->getFilter('contest')->getOptions();

            $this->assertArrayHasKey($mine->id, $options, $page);
            $this->assertArrayNotHasKey($this->huContest->id, $options, $page);
            $this->assertSame('DAM Romania (2026)', $options[$mine->id], $page);
        }
    }

    public function test_a_superadmin_reaches_every_country(): void
    {
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($super, $this->hungary);

        foreach ($this->hungarian as $name => [$page, $record]) {
            Livewire::test($page)->assertCanSeeTableRecords([$record]);
        }
    }
}
