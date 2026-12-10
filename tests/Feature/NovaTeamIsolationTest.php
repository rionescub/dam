<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Nova;
use Tests\Concerns\RequiresNovaAdmin;
use Tests\TestCase;

/**
 * Every Nova resource keeps countries apart: a national admin can neither
 * list nor open another team's records; a superadmin sees all of them.
 */
class NovaTeamIsolationTest extends TestCase
{
    use RefreshDatabase, RequiresNovaAdmin;

    protected Team $romania;

    protected Team $hungary;

    /** @var array<string, int> Nova uri key => id of a Hungarian record */
    protected array $hungarian = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);

        $huAdmin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->hungary->id]);
        $this->actingAs($huAdmin); // records below are created as Hungary's

        $contest = Contest::factory()->create(['team_id' => $this->hungary->id]);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        $details = WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'photo', 'age_group' => '6-10']);
        $score = Score::factory()->create(['work_id' => $work->id]);
        $diploma = Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'D']);
        $blog = Blog::create(['title' => 'Post', 'content' => 'Text', 'image' => 'blog/x.jpg', 'user_id' => $huAdmin->id]);

        $sponsor = new Sponsor(['name' => 'Sponsor', 'image' => 'x.png', 'type' => 'sponsor']);
        $sponsor->team_id = $this->hungary->id;
        $sponsor->saveQuietly();

        $testimonial = new Testimonials(['name' => 'Person', 'location' => 'City', 'rating' => 5, 'text' => 'Great']);
        $testimonial->team_id = $this->hungary->id;
        $testimonial->save();

        $gallery = Gallery::create(['title' => 'Winner', 'image' => 'g.jpg', 'contestant' => 'X', 'year' => 2025, 'team_id' => $this->hungary->id]);
        $contact = Contact::create(['name' => 'N', 'email' => 'n@example.com', 'subject' => 'S', 'comments' => 'C', 'team_id' => $this->hungary->id]);

        $this->hungarian = [
            'contests' => $contest->id,
            'works' => $work->id,
            'work-details' => $details->id,
            'scores' => $score->id,
            'diplomas' => $diploma->id,
            'blogs' => $blog->id,
            'sponsors' => $sponsor->id,
            'testimonials' => $testimonial->id,
            'galleries' => $gallery->id,
            'contacts' => $contact->id,
            'users' => $huAdmin->id,
        ];

        auth()->forgetGuards();
    }

    public function test_a_national_admin_cannot_open_another_teams_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);

        $opened = [];

        foreach ($this->hungarian as $resource => $id) {
            $status = $this->actingAs($admin)->getJson("/nova-api/{$resource}/{$id}")->status();

            if (! in_array($status, [403, 404], true)) {
                $opened[] = "{$resource} ({$status})";
            }
        }

        $this->assertSame([], $opened, 'Opened: '.implode(', ', $opened));
    }

    public function test_a_national_admin_does_not_list_another_teams_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);

        foreach ($this->hungarian as $resource => $id) {
            $response = $this->actingAs($admin)->getJson("/nova-api/{$resource}");

            if ($response->status() === 403) {
                continue;
            }

            $ids = collect($response->json('resources'))->pluck('id.value')->all();
            $this->assertNotContains($id, $ids, "{$resource} lists #{$id}");
        }
    }

    public function test_a_superadmin_opens_every_teams_records(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);

        foreach ($this->hungarian as $resource => $id) {
            $this->actingAs($superadmin)->getJson("/nova-api/{$resource}/{$id}")->assertOk();
        }
    }

    public function test_a_national_admin_cannot_change_or_delete_another_teams_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
        $changed = [];

        foreach ($this->hungarian as $resource => $id) {
            $update = $this->actingAs($admin)->putJson("/nova-api/{$resource}/{$id}", [])->status();
            $delete = $this->actingAs($admin)->deleteJson("/nova-api/{$resource}?resources[]={$id}")->status();

            // Validation (422) would mean it got past authorization
            if (! in_array($update, [403, 404], true)) {
                $changed[] = "{$resource} update ({$update})";
            }
            if (! $this->stillThere($resource, $id)) {
                $changed[] = "{$resource} delete ({$delete})";
            }
        }

        $this->assertSame([], $changed, 'Allowed: '.implode(', ', $changed));
    }

    /** Whether the record still exists and isn't soft-deleted. */
    protected function stillThere(string $resource, int $id): bool
    {
        $row = Nova::modelInstanceForKey($resource)->newQueryWithoutScopes()->whereKey($id)->first();

        return $row !== null && (! method_exists($row, 'trashed') || ! $row->trashed());
    }
}
