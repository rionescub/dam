<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RequiresNovaAdmin;
use Tests\TestCase;

/**
 * In Nova, a national admin manages the users of their own team only, can't
 * touch superadmins, and can't make anyone (themselves included) superadmin.
 */
class NovaUserPermissionsTest extends TestCase
{
    use RefreshDatabase, RequiresNovaAdmin;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);
        $this->admin = $this->user('admin', $this->romania);
    }

    protected function user(string $role, Team $team): User
    {
        return User::factory()->create(['role' => $role, 'current_team_id' => $team->id]);
    }

    /** Save $target through Nova's update endpoint as $as. */
    protected function novaUpdate(User $as, User $target, array $changes = [])
    {
        return $this->actingAs($as)->putJson("/nova-api/users/{$target->id}", array_merge([
            'first_name' => $target->first_name,
            'last_name' => $target->last_name,
            'email' => $target->email,
            'role' => $target->role,
            'currentTeam' => $target->current_team_id,
            'email_verified_at' => $target->email_verified_at?->toDateTimeString(),
        ], $changes));
    }

    public function test_an_admin_edits_users_of_their_team(): void
    {
        $judge = $this->user('judge', $this->romania);

        $this->novaUpdate($this->admin, $judge, ['first_name' => 'Renamed'])->assertOk();

        $this->assertSame('Renamed', $judge->fresh()->first_name);
    }

    public function test_an_admin_cannot_edit_a_user_of_another_team(): void
    {
        $foreign = $this->user('judge', $this->hungary);

        $this->novaUpdate($this->admin, $foreign, ['email' => 'taken@evil.example'])->assertForbidden();

        $this->assertNotSame('taken@evil.example', $foreign->fresh()->email);
    }

    public function test_an_admin_cannot_edit_or_delete_a_superadmin(): void
    {
        $superadmin = $this->user('superadmin', $this->romania);

        $this->novaUpdate($this->admin, $superadmin, ['email' => 'taken@evil.example'])->assertForbidden();
        $this->actingAs($this->admin)->deleteJson('/nova-api/users?resources[]='.$superadmin->id);

        $this->assertNotSame('taken@evil.example', $superadmin->fresh()->email);
        $this->assertNotSoftDeleted($superadmin);
    }

    public function test_an_admin_cannot_make_themselves_superadmin(): void
    {
        $this->novaUpdate($this->admin, $this->admin, ['role' => 'superadmin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertSame('admin', $this->admin->fresh()->role);
    }

    public function test_a_superadmin_can_still_manage_anyone(): void
    {
        $superadmin = $this->user('superadmin', $this->hungary);
        $foreign = $this->user('judge', $this->romania);

        $this->novaUpdate($superadmin, $foreign, ['first_name' => 'Renamed'])->assertOk();
        $this->assertSame('Renamed', $foreign->fresh()->first_name);
    }
}
