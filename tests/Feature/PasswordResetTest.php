<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Forgot / reset password: the emailed link always points to the real front
 * end, whatever the request claims to come from.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['app.frontend_url' => 'https://danubeartmaster.eu']);

        $team = Team::factory()->create(['link' => 'ro']);
        $this->user = User::factory()->create(['email' => 'ana+test@example.com', 'current_team_id' => $team->id]);
    }

    protected function sentResetUrl(): string
    {
        $url = null;
        Mail::assertSent(PasswordResetMail::class, function ($mail) use (&$url) {
            $url = $mail->resetUrl;

            return $mail->hasTo('ana+test@example.com');
        });

        return $url;
    }

    public function test_the_link_ignores_a_forged_origin(): void
    {
        $this->withHeaders(['Origin' => 'https://evil.example', 'Referer' => 'https://evil.example/ro/forgot-password'])
            ->postJson('/api/forgot-password', ['email' => 'ana+test@example.com'])
            ->assertOk();

        $url = $this->sentResetUrl();

        $this->assertStringStartsWith('https://danubeartmaster.eu/ro/reset-password?token=', $url);
        $this->assertStringNotContainsString('evil.example', $url);
        $this->assertStringContainsString('email=ana%2Btest%40example.com', $url);
    }

    public function test_the_emailed_token_resets_the_password_once(): void
    {
        $this->postJson('/api/forgot-password', ['email' => 'ana+test@example.com'])->assertOk();
        parse_str(parse_url($this->sentResetUrl(), PHP_URL_QUERY), $query);

        $reset = fn () => $this->postJson('/api/reset-password', [
            'email' => $query['email'],
            'token' => $query['token'],
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $reset()->assertOk();
        $this->assertTrue(Hash::check('brand-new-pass', $this->user->fresh()->password));

        $reset()->assertStatus(400);
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->postJson('/api/reset-password', [
            'email' => 'ana+test@example.com',
            'token' => 'not-a-token',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertStatus(400);

        $this->assertFalse(Hash::check('brand-new-pass', $this->user->fresh()->password));
    }
}
