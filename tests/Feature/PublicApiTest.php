<?php

namespace Tests\Feature;

use App\Mail\ContactMail;
use App\Models\Blog;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\Testimonials;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The public endpoints dam-fe calls without a login: team, page content,
 * blog, sponsors, testimonials and the contact form, each per team.
 */
class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);
    }

    /** A blog written in Nova by a user of $team: it takes the writer's team. */
    protected function blog(Team $team, string $title): Blog
    {
        $writer = User::factory()->create(['role' => 'admin', 'current_team_id' => $team->id]);
        $this->actingAs($writer);

        return Blog::create(['title' => $title, 'content' => 'Text', 'image' => 'blog/x.jpg', 'user_id' => $writer->id]);
    }

    public function test_a_team_is_found_by_its_link(): void
    {
        $this->getJson('/api/teams/ro')->assertOk()->assertJsonPath('id', $this->romania->id);
        $this->getJson('/api/teams/xx')->assertNotFound();
    }

    public function test_page_content_comes_from_the_teams_settings(): void
    {
        DB::table('nova_settings')->insert([
            ['key' => 'results_content', 'value' => 'Romanian results', 'group' => 'results', 'team_id' => $this->romania->id],
            ['key' => 'results_content', 'value' => 'Hungarian results', 'group' => 'results', 'team_id' => $this->hungary->id],
        ]);

        $this->getJson('/api/content/ro/results')->assertOk()->assertJsonPath('results_content.value', 'Romanian results');
        $this->getJson('/api/content/xx/results')->assertNotFound();
    }

    public function test_blogs_are_listed_per_team(): void
    {
        $romanian = $this->blog($this->romania, 'Romanian post');
        $hungarian = $this->blog($this->hungary, 'Hungarian post');
        auth()->forgetGuards();

        $this->assertSame($this->romania->id, (int) $romanian->team_id);

        $this->getJson('/api/blogs?locale=ro')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Romanian post');

        $this->getJson("/api/blogs/{$romanian->id}?locale=ro")->assertOk()->assertJsonPath('title', 'Romanian post');
        $this->getJson("/api/blogs/{$hungarian->id}?locale=ro")->assertNotFound();
        $this->getJson('/api/blogs?locale=xx')->assertNotFound();
    }

    public function test_sponsors_and_testimonials_are_listed_per_team(): void
    {
        foreach ([$this->romania, $this->hungary] as $team) {
            $sponsor = new Sponsor(['name' => "Sponsor {$team->link}", 'image' => 'x.png', 'type' => 'sponsor']);
            $sponsor->team_id = $team->id;
            $sponsor->saveQuietly();

            $testimonial = new Testimonials(['name' => "Person {$team->link}", 'location' => 'City', 'rating' => 5, 'text' => 'Great']);
            $testimonial->team_id = $team->id;
            $testimonial->save();
        }

        $this->getJson('/api/sponsors?link=ro')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Sponsor ro');
        $this->getJson('/api/testimonials?link=ro')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Person ro');
    }

    public function test_sponsors_and_testimonials_of_an_unknown_team_are_not_found(): void
    {
        $this->getJson('/api/sponsors?link=xx')->assertNotFound();
        $this->getJson('/api/testimonials?link=xx')->assertNotFound();
    }

    public function test_the_contact_form_is_saved_and_mailed_to_the_teams_addresses(): void
    {
        Mail::fake();
        config(['app.env' => 'local']); // no reCAPTCHA call
        DB::table('nova_settings')->insert([
            ['key' => 'email_1', 'value' => 'office@ro.example', 'group' => 'emails', 'team_id' => $this->romania->id],
            ['key' => 'email_1', 'value' => 'office@hu.example', 'group' => 'emails', 'team_id' => $this->hungary->id],
        ]);

        $this->postJson('/api/contact', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'subject' => 'Question',
            'comments' => 'When is the ceremony?', 'recaptcha' => 'token', 'team' => 'ro',
        ])->assertCreated();

        $this->assertDatabaseHas('contacts', ['email' => 'ana@example.com', 'team_id' => $this->romania->id]);
        Mail::assertSent(ContactMail::class, fn ($mail) => $mail->hasTo('office@ro.example') && ! $mail->hasTo('office@hu.example'));
    }

    public function test_the_contact_form_validates_its_input(): void
    {
        $this->postJson('/api/contact', ['email' => 'not-an-email', 'team' => 'xx'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'subject', 'comments', 'recaptcha', 'team']);
    }

    public function test_nova_lists_each_teams_blogs_to_its_admins(): void
    {
        $romanian = $this->blog($this->romania, 'Romanian post');
        $this->blog($this->hungary, 'Hungarian post');

        foreach (['admin', 'organizer'] as $role) {
            $user = User::factory()->create(['role' => $role, 'current_team_id' => $this->romania->id]);
            $request = \Laravel\Nova\Http\Requests\NovaRequest::create('/')->setUserResolver(fn () => $user);

            $this->assertSame([$romanian->id], \App\Nova\Blog::indexQuery($request, Blog::query())->pluck('id')->all(), $role);
        }

        $superadmin = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);
        $request = \Laravel\Nova\Http\Requests\NovaRequest::create('/')->setUserResolver(fn () => $superadmin);
        $this->assertCount(2, \App\Nova\Blog::indexQuery($request, Blog::query())->get());
    }
}
