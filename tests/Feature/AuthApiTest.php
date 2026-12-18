<?php

namespace Tests\Feature;

use App\Mail\UserConfirmationMail;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Login, registration, email verification, profile, logout and account
 * deletion through the API dam-fe uses.
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => bcrypt('secret-pass'),
            'role' => 'contestant',
            'current_team_id' => $this->romania->id,
        ]);
    }

    protected function login(array $overrides = [])
    {
        return $this->postJson('/api/login', array_merge([
            'email' => 'ana@example.com',
            'password' => 'secret-pass',
            'link' => 'ro',
        ], $overrides));
    }

    public function test_login_returns_a_token_and_the_user(): void
    {
        $token = $this->login()
            ->assertOk()
            ->assertJsonPath('user.email', 'ana@example.com')
            ->assertJsonPath('user.role', 'contestant')
            ->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/user?team=ro')
            ->assertOk()
            ->assertJsonPath('email', 'ana@example.com');
    }

    public function test_login_refuses_a_wrong_password(): void
    {
        $this->login(['password' => 'wrong-pass'])->assertUnauthorized();
    }

    public function test_login_refuses_an_unverified_account(): void
    {
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->login()->assertUnauthorized();
    }

    public function test_login_refuses_another_teams_site(): void
    {
        Team::factory()->create(['link' => 'hu']);

        $this->login(['link' => 'hu'])->assertUnauthorized();
        $this->login(['link' => 'xx'])->assertNotFound();
    }

    public function test_the_user_endpoint_refuses_another_teams_site(): void
    {
        Team::factory()->create(['link' => 'hu']);

        $this->actingAs($this->user)->getJson('/api/user?team=hu')->assertUnauthorized();
    }

    public function test_register_creates_a_contestant_in_the_team_and_sends_the_confirmation(): void
    {
        $this->postJson('/api/register', [
            'first_name' => 'Ion',
            'last_name' => 'Pop',
            'email' => 'ion@example.com',
            'password' => 'secret-pass',
            'confirm_password' => 'secret-pass',
            'recaptcha' => 'token',
            'team_slug' => 'ro',
            'site_url' => 'https://danubeartmaster.eu/ro',
        ])->assertCreated()->assertJsonStructure(['user'])->assertJsonMissingPath('token');

        $user = User::where('email', 'ion@example.com')->firstOrFail();
        $this->assertSame('contestant', $user->role);
        $this->assertSame($this->romania->id, (int) $user->current_team_id);
        $this->assertTrue($user->teams()->whereKey($this->romania->id)->exists());
        Mail::assertSent(UserConfirmationMail::class, fn ($mail) => $mail->hasTo('ion@example.com')
            && str_contains($mail->verificationUrl, $user->email_verification_token));
    }

    public function test_a_new_account_needs_no_recaptcha_token_and_logs_in_only_after_confirming_the_email(): void
    {
        $this->postJson('/api/register', [
            'first_name' => 'Maria',
            'last_name' => 'Pop',
            'email' => 'maria@example.com',
            'password' => 'secret-pass',
            'confirm_password' => 'secret-pass',
            'team_slug' => 'ro',
            'site_url' => 'https://danubeartmaster.eu/ro',
        ])->assertCreated();

        $user = User::where('email', 'maria@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->login(['email' => 'maria@example.com'])->assertUnauthorized();

        $this->postJson('/api/verify-email', ['token' => $user->email_verification_token])->assertOk();
        $this->login(['email' => 'maria@example.com'])->assertOk();
    }

    public function test_the_confirmation_link_always_points_to_the_real_site(): void
    {
        config(['app.frontend_url' => 'https://danubeartmaster.eu']);

        // site_url comes from the browser: a link to another site would hand it the token
        $this->postJson('/api/register', [
            'first_name' => 'Maria',
            'last_name' => 'Pop',
            'email' => 'maria@example.com',
            'password' => 'secret-pass',
            'confirm_password' => 'secret-pass',
            'team_slug' => 'ro',
            'site_url' => 'https://evil.example',
        ])->assertCreated();

        $token = User::where('email', 'maria@example.com')->value('email_verification_token');
        Mail::assertSent(UserConfirmationMail::class, fn ($mail) => $mail->verificationUrl === "https://danubeartmaster.eu/ro/verify-email?token={$token}");
    }

    public function test_register_validates_its_input(): void
    {
        $this->postJson('/api/register', [
            'first_name' => 'Ion',
            'last_name' => 'Pop',
            'email' => 'ana@example.com',
            'password' => 'secret-pass',
            'confirm_password' => 'different',
            'recaptcha' => 'token',
            'team_slug' => 'xx',
        ])->assertStatus(422)->assertJsonStructure(['error' => ['email', 'password', 'team_slug']]);

        $this->assertSame(1, User::count());
    }

    public function test_verify_email_accepts_the_token_and_refuses_others(): void
    {
        $this->user->forceFill(['email_verified_at' => null, 'email_verification_token' => 'abc123'])->save();

        $this->postJson('/api/verify-email', ['token' => 'nope'])->assertStatus(400);
        $this->postJson('/api/verify-email', ['token' => 'abc123'])->assertOk();
        $this->assertNotNull($this->user->fresh()->email_verified_at);

        // The link keeps working if opened again
        $this->postJson('/api/verify-email', ['token' => 'abc123'])->assertOk();
    }

    public function test_the_profile_is_only_shown_on_the_users_team_site(): void
    {
        Team::factory()->create(['link' => 'hu']);

        $this->actingAs($this->user)->getJson('/api/user/profile?team=ro')->assertOk()->assertJsonPath('email', 'ana@example.com');
        $this->actingAs($this->user)->getJson('/api/user/profile?team=hu')->assertNotFound();
    }

    public function test_logout_ends_the_users_sessions(): void
    {
        $token = $this->login()->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/logout')->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_user_can_delete_their_account(): void
    {
        $this->actingAs($this->user)->deleteJson('/api/user')->assertOk();

        $this->assertSoftDeleted($this->user);
    }

    public function test_api_endpoints_need_a_login(): void
    {
        foreach (['/api/user?team=ro', '/api/works', '/api/scores', '/api/diplomas', '/api/contests'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
    }
}
