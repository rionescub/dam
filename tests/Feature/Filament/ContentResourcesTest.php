<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Blogs\Pages\CreateBlog;
use App\Filament\Resources\Blogs\Pages\ListBlogs;
use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Filament\Resources\Galleries\Pages\ManageGalleries;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Filament\Resources\Teams\Pages\CreateTeam;
use App\Filament\Resources\Teams\Pages\ListTeams;
use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Blog;
use App\Models\Contact;
use App\Models\Contest;
use App\Models\Gallery;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\Testimonials;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * Site content in the Filament admin (Blog, Sponsors, Testimonials,
 * Gallery, Messages) and Countries: each country sees and saves only its
 * own, with Nova's permissions.
 */
class ContentResourcesTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
    }

    /** @param  class-string  $model */
    protected function make(string $model, Team $team, array $attributes): mixed
    {
        $record = new $model;
        $record->forceFill($attributes + ['team_id' => $team->id])->saveQuietly();

        return $record;
    }

    public function test_every_content_page_opens(): void
    {
        $this->actingAs($this->admin);

        foreach (['blogs', 'blogs/create', 'sponsors', 'testimonials', 'galleries', 'contacts'] as $page) {
            $this->get("/manage/ro/{$page}")->assertOk();
        }
    }

    // ------------------------------------------------------------ blog

    public function test_blog_lists_the_countrys_posts_and_saves_new_ones_to_it(): void
    {
        $mine = $this->make(Blog::class, $this->romania, ['title' => 'Ours', 'content' => 'x', 'image' => 'blog/a.jpg', 'user_id' => $this->admin->id]);
        $foreign = $this->make(Blog::class, $this->hungary, ['title' => 'Theirs', 'content' => 'x', 'image' => 'blog/b.jpg', 'user_id' => $this->admin->id]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ListBlogs::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);

        Livewire::test(CreateBlog::class)
            ->fillForm(['title' => 'Winners announced', 'content' => '<p>Congratulations</p>', 'image' => UploadedFile::fake()->image('w.jpg')])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = Blog::where('title', 'Winners announced')->sole();
        $this->assertSame($this->romania->id, (int) $post->team_id);
        $this->assertSame($this->admin->id, (int) $post->user_id);
        Storage::disk('public')->assertExists($post->image);
    }

    public function test_the_blog_is_for_admins_as_in_nova(): void
    {
        // BlogPolicy::viewAny: admins only (organizers never had the Blog in Nova either)
        $organizer = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]);
        $post = $this->make(Blog::class, $this->romania, ['title' => 'Mine', 'content' => 'x', 'image' => 'blog/a.jpg', 'user_id' => $organizer->id]);

        $this->actingAs($organizer)->get('/manage/ro/blogs')->assertForbidden();
        $this->actingAs($this->admin)->get("/manage/ro/blogs/{$post->id}/edit")->assertOk();
    }

    // ------------------------------------------------------------ sponsors

    public function test_sponsors_are_per_country_and_linked_to_contests(): void
    {
        $this->actingAs($this->admin);
        $contest = Contest::factory()->create(['team_id' => $this->romania->id]);
        $foreign = $this->make(Sponsor::class, $this->hungary, ['name' => 'Foreign Co']);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageSponsors::class)
            ->assertCanNotSeeTableRecords([$foreign])
            ->callAction('create', ['name' => 'Paint Co', 'type' => 'sponsor', 'url' => 'https://paint.example', 'contests' => [$contest->id]])
            ->assertHasNoActionErrors();

        $sponsor = Sponsor::where('name', 'Paint Co')->sole();
        $this->assertSame($this->romania->id, (int) $sponsor->team_id);
        $this->assertSame([$contest->id], $sponsor->contests()->pluck('contests.id')->all());
    }

    public function test_organizers_see_sponsors_but_only_admins_change_them(): void
    {
        $sponsor = $this->make(Sponsor::class, $this->romania, ['name' => 'Paint Co']);
        $this->actingInAdmin(User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]), $this->romania);

        Livewire::test(ManageSponsors::class)
            ->assertCanSeeTableRecords([$sponsor])
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $sponsor);
    }

    // ------------------------------------------------------------ testimonials, gallery, messages

    public function test_testimonials_are_saved_to_the_country(): void
    {
        $foreign = $this->make(Testimonials::class, $this->hungary, ['name' => 'Anna', 'location' => 'Pecs', 'text' => 'x', 'rating' => 5]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageTestimonials::class)
            ->assertCanNotSeeTableRecords([$foreign])
            ->callAction('create', ['name' => 'Ioana', 'location' => 'Galati', 'text' => 'Great contest', 'rating' => 4])
            ->assertHasNoActionErrors();

        $this->assertSame($this->romania->id, (int) Testimonials::withoutGlobalScopes()->where('name', 'Ioana')->value('team_id'));
    }

    public function test_gallery_is_per_country_and_needs_a_picture(): void
    {
        $foreign = $this->make(Gallery::class, $this->hungary, ['title' => 'Tisza', 'contestant' => 'A', 'year' => 2024, 'image' => 'old/a.jpg']);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageGalleries::class)
            ->assertCanNotSeeTableRecords([$foreign])
            ->callAction('create', ['title' => 'River', 'contestant' => 'Ioana', 'year' => 2024])
            ->assertHasActionErrors(['image' => 'required']);

        Livewire::test(ManageGalleries::class)
            ->callAction('create', ['title' => 'River', 'contestant' => 'Ioana', 'year' => 2024, 'image' => UploadedFile::fake()->image('r.jpg')])
            ->assertHasNoActionErrors();

        $this->assertSame($this->romania->id, (int) Gallery::where('title', 'River')->value('team_id'));
    }

    public function test_messages_are_per_country_with_a_reply_link(): void
    {
        $mine = $this->make(Contact::class, $this->romania, ['name' => 'Ana', 'email' => 'ana@example.com', 'subject' => 'Deadline', 'comments' => 'When?']);
        $foreign = $this->make(Contact::class, $this->hungary, ['name' => 'Bela', 'email' => 'b@example.com', 'subject' => 'Hi', 'comments' => 'x']);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageContacts::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$foreign])
            ->assertTableActionHasUrl('reply', 'mailto:ana@example.com?subject=Re%3A%20Deadline', $mine);
    }

    // ------------------------------------------------------------ countries

    public function test_only_superadmins_manage_countries(): void
    {
        $this->actingAs($this->admin)->get('/manage/ro/countries')->assertForbidden();

        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);
        $this->actingInAdmin($super, $this->romania);

        Livewire::test(ListTeams::class)->assertCanSeeTableRecords([$this->romania, $this->hungary]);
        Livewire::test(CreateTeam::class)
            ->fillForm(['name' => 'Bulgaria', 'link' => 'BG Site'])
            ->call('create')
            ->assertHasFormErrors(['link'])
            ->fillForm(['name' => 'Bulgaria', 'link' => 'bg'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertTrue(Team::where('link', 'bg')->exists());

        Livewire::test(CreateTeam::class)
            ->fillForm(['name' => 'Again', 'link' => 'ro'])
            ->call('create')
            ->assertHasFormErrors(['link' => 'unique']);
    }
}
