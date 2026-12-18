<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PUT /api/user lets users change their own name, email and password, but
 * never their team.
 */
class UserProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_move_themselves_into_another_team(): void
    {
        $romania = Team::factory()->create(['link' => 'ro']);
        $hungary = Team::factory()->create(['link' => 'hu']);
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $romania->id]);

        $this->actingAs($admin)
            ->putJson('/api/user', ['first_name' => 'Ana', 'current_team_id' => $hungary->id])
            ->assertOk();

        $admin->refresh();
        $this->assertSame('Ana', $admin->first_name);
        $this->assertSame($romania->id, (int) $admin->current_team_id);
    }

    public function test_the_name_and_password_can_be_changed(): void
    {
        $user = User::factory()->create(['current_team_id' => Team::factory()->create(['link' => 'ro'])->id]);

        $this->actingAs($user)
            ->putJson('/api/user', [
                'last_name' => 'Pop',
                'password' => 'new-password-1',
                'password_confirmation' => 'new-password-1',
                // A new password needs the current one (SecuritySweepTest)
                'current_password' => 'password',
            ])
            ->assertOk();

        $user->refresh();
        $this->assertSame('Pop', $user->last_name);
        $this->assertTrue(password_verify('new-password-1', $user->password));
    }
}
