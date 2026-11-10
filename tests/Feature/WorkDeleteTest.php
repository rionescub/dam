<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DELETE /api/works/{id}: only the participant who submitted a work.
 */
class WorkDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $owner;

    protected Work $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['link' => 'ro']);
        $this->owner = $this->user('contestant');
        $contest = Contest::factory()->create(['team_id' => $this->team->id]);
        $this->work = Work::factory()->create(['contest_id' => $contest->id, 'user_id' => $this->owner->id]);
    }

    protected function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'current_team_id' => $this->team->id]);
    }

    public function test_a_judge_cannot_delete_a_participants_work(): void
    {
        $this->actingAs($this->user('judge'))->deleteJson("/api/works/{$this->work->id}")->assertNotFound();

        $this->assertNotSoftDeleted($this->work);
    }

    public function test_another_participant_cannot_delete_it(): void
    {
        $this->actingAs($this->user('contestant'))->deleteJson("/api/works/{$this->work->id}")->assertNotFound();

        $this->assertNotSoftDeleted($this->work);
    }

    public function test_the_owner_can_delete_it(): void
    {
        $this->actingAs($this->owner)->deleteJson("/api/works/{$this->work->id}")->assertOk();

        $this->assertSoftDeleted($this->work);
    }
}
