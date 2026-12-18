<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\Blog;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Services\VideoLinks\MediaProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Holes found by the December 2026 security sweep of the 2027 revamp, each
 * reproduced against a local install before it was closed.
 */
class SecuritySweepTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['link' => 'ro']);
    }

    protected function participant(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'contestant',
            'current_team_id' => $this->team->id,
            'password' => Hash::make('Passw0rd!x'),
        ], $attributes));
    }

    protected function diplomaOf(User $owner, ?Team $team = null): Diploma
    {
        $contest = Contest::factory()->create(['team_id' => ($team ?? $this->team)->id]);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'user_id' => $owner->id]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'Galati', 'type' => 'artwork', 'age_group' => '6-11']);

        return Diploma::create([
            'user_id' => $owner->id,
            'contest_id' => $contest->id,
            'work_id' => $work->id,
            'description' => 'Diploma',
        ]);
    }

    // 1. Fortify's own pages let anyone open a session without confirming an email

    public function test_fortify_does_not_register_or_log_in_on_its_own_routes(): void
    {
        $this->post('/register', [
            'name' => 'x', 'email' => 'x@example.com',
            'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x',
        ])->assertNotFound();

        $this->post('/login', ['email' => 'x@example.com', 'password' => 'Passw0rd!x'])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        $this->assertGuest();
    }

    public function test_a_participant_with_a_session_cannot_download_diplomas_from_the_admin(): void
    {
        $diploma = $this->diplomaOf($this->participant());

        $this->actingAs($this->participant())->get(route('diploma.download', $diploma))->assertForbidden();
    }

    public function test_an_organizer_cannot_download_another_teams_diploma_from_the_admin(): void
    {
        $hungary = Team::factory()->create(['link' => 'hu']);
        $diploma = $this->diplomaOf($this->participant(['current_team_id' => $hungary->id]), $hungary);
        $organizer = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->team->id]);

        $response = $this->actingAs($organizer)->get(route('diploma.download', $diploma));

        $this->assertContains($response->status(), [403, 404]);
    }

    // 2 and 4. Secrets in serialized users

    public function test_registering_does_not_hand_back_the_email_confirmation_token(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/register', [
            'first_name' => 'Maria', 'last_name' => 'Pop', 'email' => 'maria@example.com',
            'password' => 'Passw0rd!x', 'confirm_password' => 'Passw0rd!x', 'team_slug' => 'ro',
        ])->assertCreated();

        $this->assertNotNull(User::where('email', 'maria@example.com')->value('email_verification_token'));
        $this->assertStringNotContainsString('email_verification_token', $response->getContent());
    }

    public function test_a_serialized_user_never_carries_tokens_or_two_factor_secrets(): void
    {
        $user = $this->participant();
        $user->forceFill([
            'email_verification_token' => 'tok',
            'two_factor_secret' => 'secret',
            'two_factor_recovery_codes' => 'codes',
            'auth_token' => 'legacy',
        ])->save();

        foreach (['email_verification_token', 'two_factor_secret', 'two_factor_recovery_codes', 'auth_token', 'password', 'remember_token'] as $key) {
            $this->assertArrayNotHasKey($key, $user->fresh()->toArray(), $key);
        }
    }

    public function test_the_public_blog_shows_only_the_authors_name(): void
    {
        $author = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->team->id]);
        $blog = new Blog;
        $blog->forceFill(['title' => 'News', 'content' => '<p>Hi</p>', 'image' => 'blog.jpg', 'team_id' => $this->team->id, 'user_id' => $author->id])->save();

        $user = $this->getJson('/api/blogs?locale=ro')->assertOk()->json('data.0.user');

        $this->assertEqualsCanonicalizing(['id', 'first_name', 'last_name'], array_keys($user));
    }

    // 3. Children's contact details on the public results page

    public function test_works_on_the_front_do_not_show_contact_or_school_details(): void
    {
        $owner = $this->participant();
        $contest = Contest::factory()->create(['team_id' => $this->team->id]);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'user_id' => $owner->id, 'view_on_front' => 1]);
        WorkDetails::create([
            'work_id' => $work->id, 'full_name' => 'Ana Pop', 'type' => 'artwork', 'age_group' => '6-11',
            'phone' => '0722000000', 'school' => 'Scoala 1', 'school_address' => 'Str. 1', 'mentor' => 'Ion', 'city' => 'Galati',
        ]);

        $front = $this->getJson('/api/works-front?link=ro')->assertOk()->json('0');

        $this->assertSame('Ana Pop', $front['details']['full_name']);
        $this->assertSame((int) $contest->start_date->year, (int) $front['year']);
        foreach (['user_id', 'total_score', 'video_status'] as $key) {
            $this->assertArrayNotHasKey($key, $front, $key);
        }
        foreach (['phone', 'school', 'school_address', 'mentor', 'city', 'school_director'] as $key) {
            $this->assertArrayNotHasKey($key, $front['details'], $key);
        }
    }

    // 5. Password guessing

    public function test_api_login_is_rate_limited(): void
    {
        $this->participant(['email' => 'ana@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => "wrong-$i", 'link' => 'ro'])->assertUnauthorized();
        }

        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'Passw0rd!x', 'link' => 'ro'])
            ->assertStatus(429);
    }

    // 6. Reset emails: no account probing, no mailbox flooding

    public function test_forgot_password_answers_the_same_for_unknown_addresses(): void
    {
        Mail::fake();
        $this->participant(['email' => 'ana@example.com']);

        $known = $this->postJson('/api/forgot-password', ['email' => 'ana@example.com'])->assertOk();
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $this->assertSame($known->json('message'), $unknown->json('message'));
        Mail::assertSentCount(1);
    }

    public function test_forgot_password_sends_one_email_a_minute_per_account(): void
    {
        Mail::fake();
        $this->participant(['email' => 'ana@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/forgot-password', ['email' => 'ana@example.com'])->assertOk();
        }

        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_forgot_password_is_rate_limited_per_visitor(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/forgot-password', ['email' => "n$i@example.com"])->assertOk();
        }

        $this->postJson('/api/forgot-password', ['email' => 'n9@example.com'])->assertStatus(429);
    }

    // 7. Confirming an email without a token

    public function test_verify_email_needs_a_token(): void
    {
        $user = $this->participant();
        $user->forceFill(['email_verified_at' => null, 'email_verification_token' => null])->save();

        $this->postJson('/api/verify-email', [])->assertStatus(422);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    // Works can't be swapped after submissions close

    public function test_a_work_cannot_be_changed_after_submissions_close(): void
    {
        $owner = $this->participant();
        $contest = Contest::factory()->create([
            'team_id' => $this->team->id,
            'start_date' => now()->subMonths(2), 'end_date' => now()->subMonth(),
            'jury_date' => now()->subWeek(), 'ceremony_date' => now()->addWeek(),
        ]);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'user_id' => $owner->id, 'name' => 'Original']);

        $this->actingAs($owner)->putJson("/api/works/{$work->id}", ['title' => 'Swapped', 'description' => 'New'])->assertForbidden();

        $this->assertSame('Original', $work->fresh()->name);
    }

    // Changing the email or password needs the current password

    public function test_changing_the_email_or_password_needs_the_current_password(): void
    {
        $user = $this->participant();

        $this->actingAs($user)->putJson('/api/user', [
            'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertStatus(422);

        $this->actingAs($user)->putJson('/api/user', ['email' => 'thief@example.com'])->assertStatus(422);

        $this->actingAs($user)->putJson('/api/user', [
            'password' => 'new-password-1', 'password_confirmation' => 'new-password-1', 'current_password' => 'wrong',
        ])->assertStatus(422);

        $user->refresh();
        $this->assertTrue(Hash::check('Passw0rd!x', $user->password));
        $this->assertNotSame('thief@example.com', $user->email);

        $this->actingAs($user)->putJson('/api/user', [
            'password' => 'new-password-1', 'password_confirmation' => 'new-password-1', 'current_password' => 'Passw0rd!x',
        ])->assertOk();
        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
    }

    public function test_the_profile_form_still_saves_the_name_with_the_unchanged_email(): void
    {
        $user = $this->participant();

        $this->actingAs($user)->putJson('/api/user', ['first_name' => 'Ana', 'email' => $user->email])->assertOk();

        $this->assertSame('Ana', $user->fresh()->first_name);
    }

    // ffprobe only reads over the web, never local files or other protocols

    public function test_ffprobe_is_limited_to_web_protocols(): void
    {
        Process::fake(['*' => Process::result('{"format":{"duration":"10"},"streams":[{"codec_type":"video"}]}')]);

        app(MediaProbe::class)->probe('https://dl.dropboxusercontent.com/s/abc/v.mp4');

        Process::assertRan(function ($process) {
            $command = (array) $process->command;
            $i = array_search('-protocol_whitelist', $command, true);

            return $i !== false && $command[$i + 1] === 'https,tls,tcp';
        });
    }
}
