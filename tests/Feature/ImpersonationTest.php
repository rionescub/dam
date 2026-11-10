<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Nova\Actions\ViewFrontEndAsUser;
use App\Services\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Laravel\Nova\Fields\ActionFields;
use Mockery;
use Tests\TestCase;

/**
 * Admins can open dam-fe as another user from Nova, read-only, without
 * touching that user's own logins.
 */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $admin;

    protected User $judge;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://fe.test']);

        $this->team = Team::factory()->create(['link' => 'ro']);
        $this->admin = $this->user('admin');
        $this->judge = $this->user('judge', ['first_name' => 'Ana', 'last_name' => 'Pop']);
    }

    protected function user(string $role, array $attributes = [], ?Team $team = null): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'current_team_id' => ($team ?? $this->team)->id,
        ], $attributes));
    }

    /** Run the Nova action as $admin and return the one-time code from the URL it opens. */
    protected function codeFor(User $target, ?User $admin = null): string
    {
        $this->actingAs($admin ?? $this->admin);

        $response = (new ViewFrontEndAsUser)->handle(new ActionFields(collect(), collect()), collect([$target]));

        $url = $response['openInNewTab'];
        $this->assertStringStartsWith('https://fe.test/ro/impersonate?code=', $url);

        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query['code'];
    }

    /** Start impersonating $target through the API and return the token. */
    protected function startAs(User $target): string
    {
        $code = $this->codeFor($target);
        auth()->forgetGuards();

        return $this->postJson('/api/impersonate', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('user.email', $target->email)
            ->assertJsonPath('user.impersonated_by.first_name', $this->admin->first_name)
            ->json('token');
    }

    protected function bearer(string $token): static
    {
        auth()->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_an_admin_sees_the_front_end_as_the_user(): void
    {
        $token = $this->startAs($this->judge);

        $this->bearer($token)
            ->getJson('/api/user?team=ro')
            ->assertOk()
            ->assertJsonPath('email', $this->judge->email)
            ->assertJsonPath('impersonated_by.first_name', $this->admin->first_name);
    }

    public function test_a_normal_login_is_not_marked_as_impersonated(): void
    {
        $token = $this->judge->createToken('auth_token')->plainTextToken;

        $this->bearer($token)
            ->getJson('/api/user?team=ro')
            ->assertOk()
            ->assertJsonPath('impersonated_by', null);
    }

    public function test_the_code_works_once_and_only_for_a_minute(): void
    {
        $code = $this->codeFor($this->judge);
        auth()->forgetGuards();

        $this->postJson('/api/impersonate', ['code' => $code])->assertOk();
        $this->postJson('/api/impersonate', ['code' => $code])->assertForbidden();

        $late = $this->codeFor($this->judge);
        auth()->forgetGuards();
        $this->travel(Impersonation::CODE_TTL_SECONDS + 1)->seconds();

        $this->postJson('/api/impersonate', ['code' => $late])->assertForbidden();
    }

    public function test_the_token_expires_after_two_hours(): void
    {
        $token = $this->startAs($this->judge);

        $this->travel(Impersonation::TOKEN_TTL_HOURS)->hours();
        $this->travel(1)->minutes();

        $this->bearer($token)->getJson('/api/user?team=ro')->assertUnauthorized();
    }

    public function test_impersonating_is_read_only(): void
    {
        $this->travelTo(Carbon::parse('2026-10-25 12:00:00'));
        $contest = Contest::factory()->create([
            'team_id' => $this->team->id,
            'jury_date' => '2026-10-20',
            'ceremony_date' => '2026-11-07',
        ]);
        $work = Work::factory()->create(['contest_id' => $contest->id]);

        $token = $this->startAs($this->judge);

        $this->bearer($token)->getJson('/api/works')->assertOk();

        $this->bearer($token)
            ->postJson('/api/scores', ['work_id' => $work->id, 'attribute' => 'creativity_score', 'score' => 7])
            ->assertForbidden()
            ->assertJsonPath('message', 'Read-only while viewing as another user.');

        $this->bearer($token)->putJson('/api/user', ['first_name' => 'Hacked'])->assertForbidden();

        $this->assertDatabaseCount('scores', 0);
        $this->assertSame('Ana', $this->judge->fresh()->first_name);
    }

    public function test_stopping_only_removes_the_impersonation_token(): void
    {
        $own = $this->judge->createToken('auth_token')->plainTextToken;
        $token = $this->startAs($this->judge);

        $this->bearer($token)->postJson('/api/impersonate/stop')->assertOk();

        $this->bearer($token)->getJson('/api/user?team=ro')->assertUnauthorized();
        $this->bearer($own)->getJson('/api/user?team=ro')->assertOk();
    }

    public function test_logging_out_while_impersonating_keeps_the_users_own_logins(): void
    {
        $own = $this->judge->createToken('auth_token')->plainTextToken;
        $token = $this->startAs($this->judge);

        $this->bearer($token)->postJson('/api/logout')->assertOk();

        $this->bearer($token)->getJson('/api/user?team=ro')->assertUnauthorized();
        $this->bearer($own)->getJson('/api/user?team=ro')->assertOk();
    }

    public function test_start_and_stop_are_logged(): void
    {
        Log::spy();

        $token = $this->startAs($this->judge);
        $this->bearer($token)->postJson('/api/impersonate/stop');

        Log::shouldHaveReceived('info')->with('Impersonation started', Mockery::on(
            fn ($context) => $context['admin_id'] === $this->admin->id && $context['user_id'] === $this->judge->id
        ))->once();
        Log::shouldHaveReceived('info')->with('Impersonation stopped', Mockery::on(
            fn ($context) => $context['admin_id'] === $this->admin->id && $context['user_id'] === $this->judge->id
        ))->once();
    }

    public function test_who_can_impersonate_whom(): void
    {
        $impersonation = new Impersonation;
        $otherTeam = Team::factory()->create(['link' => 'hu']);
        $superadmin = $this->user('superadmin');
        $otherSuperadmin = $this->user('superadmin');
        $otherAdmin = $this->user('admin');
        $contestant = $this->user('contestant');
        $foreignJudge = $this->user('judge', team: $otherTeam);
        $foreignAdmin = $this->user('admin', team: $otherTeam);

        // Admins: non-admin users of their own team only
        $this->assertTrue($impersonation->canImpersonate($this->admin, $this->judge));
        $this->assertTrue($impersonation->canImpersonate($this->admin, $contestant));
        $this->assertFalse($impersonation->canImpersonate($this->admin, $foreignJudge));
        $this->assertFalse($impersonation->canImpersonate($this->admin, $otherAdmin));
        $this->assertFalse($impersonation->canImpersonate($this->admin, $superadmin));
        $this->assertFalse($impersonation->canImpersonate($this->admin, $this->admin));

        // Superadmins: anyone but superadmins
        $this->assertTrue($impersonation->canImpersonate($superadmin, $foreignJudge));
        $this->assertTrue($impersonation->canImpersonate($superadmin, $foreignAdmin));
        $this->assertFalse($impersonation->canImpersonate($superadmin, $otherSuperadmin));

        // Nobody below admin
        $this->assertFalse($impersonation->canImpersonate($this->judge, $contestant));
        $this->assertFalse($impersonation->canImpersonate($this->user('organizer'), $contestant));
    }

    public function test_the_nova_action_refuses_a_user_the_admin_cannot_view(): void
    {
        $this->actingAs($this->admin);

        $response = (new ViewFrontEndAsUser)->handle(
            new ActionFields(collect(), collect()),
            collect([$this->user('superadmin')])
        );

        $this->assertArrayHasKey('danger', $response);
    }
}
