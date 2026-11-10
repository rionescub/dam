<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Only judges score works. Admins and superadmins see exactly what judges
 * see on the rate page (the works being judged), but cannot score them.
 */
class ScoringRolesTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected Work $judgedWork;

    protected Work $pastWork;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-25 12:00:00'));

        $this->team = Team::factory()->create(['link' => 'ro']);

        User::factory()->create();

        $judging = Contest::factory()->create([
            'team_id' => $this->team->id,
            'jury_date' => '2026-10-20 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);

        $past = Contest::factory()->create([
            'team_id' => $this->team->id,
            'jury_date' => '2025-10-20 00:00:00',
            'ceremony_date' => '2025-11-07 00:00:00',
        ]);

        $this->judgedWork = Work::factory()->create(['contest_id' => $judging->id]);
        $this->pastWork = Work::factory()->create(['contest_id' => $past->id]);
    }

    protected function user(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'current_team_id' => $this->team->id,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function judgeViewRoles(): array
    {
        return [
            'judge' => ['judge'],
            'admin' => ['admin'],
            'superadmin' => ['superadmin'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function nonScoringRoles(): array
    {
        return [
            'admin' => ['admin'],
            'superadmin' => ['superadmin'],
            'organizer' => ['organizer'],
            'contestant' => ['contestant'],
        ];
    }

    #[DataProvider('judgeViewRoles')]
    public function test_judges_and_admins_see_only_the_works_being_judged(string $role): void
    {
        $this->actingAs($this->user($role))
            ->getJson('/api/works')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->judgedWork->id);
    }

    public function test_admins_do_not_see_the_judges_scores(): void
    {
        Score::factory()->create([
            'work_id' => $this->judgedWork->id,
            'user_id' => $this->user('judge')->id,
        ]);

        $admin = $this->user('admin');

        $this->actingAs($admin)->getJson('/api/scores')->assertOk()->assertJsonCount(0);

        $this->actingAs($admin)
            ->getJson('/api/works')
            ->assertJsonCount(0, 'data.0.scores');
    }

    public function test_a_judge_can_score(): void
    {
        $this->actingAs($this->user('judge'))
            ->postJson('/api/scores', [
                'work_id' => $this->judgedWork->id,
                'attribute' => 'creativity_score',
                'score' => 7,
            ])
            ->assertCreated();
    }

    #[DataProvider('nonScoringRoles')]
    public function test_other_roles_cannot_score(string $role): void
    {
        $user = $this->user($role);

        $this->actingAs($user)
            ->postJson('/api/scores', [
                'work_id' => $this->judgedWork->id,
                'attribute' => 'creativity_score',
                'score' => 7,
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only judges can score works.');

        $this->actingAs($user)
            ->putJson("/api/scores/{$this->judgedWork->id}/finalize")
            ->assertForbidden();

        $this->assertDatabaseCount('scores', 0);
    }

    #[DataProvider('nonScoringRoles')]
    public function test_other_roles_cannot_update_a_score(string $role): void
    {
        $user = $this->user($role);

        $score = Score::factory()->create([
            'work_id' => $this->judgedWork->id,
            'user_id' => $user->id,
            'creativity_score' => 5,
        ]);

        $this->actingAs($user)
            ->putJson("/api/scores/{$score->id}/update", [
                'work_id' => $this->judgedWork->id,
                'attribute' => 'creativity_score',
                'score' => 9,
            ])
            ->assertForbidden();

        $this->assertSame(5, (int) $score->fresh()->creativity_score);
    }
}
