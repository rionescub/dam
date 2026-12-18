<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Diplomas\Pages\ManageDiplomas;
use App\Filament\Resources\Scores\Pages\ManageScores;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Mail\UserConfirmationMail;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * Users, Scores and Diplomas in the Filament admin keep Nova's rules:
 * countries apart (#37), admins can't touch superadmins or hand out the
 * superadmin role (#36), scores are corrected or reopened by admins only.
 */
class PeopleScoresDiplomasTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
    }

    protected function user(string $role, ?Team $team = null): User
    {
        return User::factory()->create(['role' => $role, 'current_team_id' => ($team ?? $this->romania)->id]);
    }

    // ------------------------------------------------------------ users

    public function test_admins_see_their_countrys_users_only(): void
    {
        $mine = $this->user('contestant');
        $foreign = $this->user('contestant', $this->hungary);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);

        $this->actingAs($this->admin)->get('/admin/ro/users')->assertOk();
    }

    public function test_a_new_user_joins_the_country_can_log_in_and_has_a_hashed_password(): void
    {
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->callAction('create', [
                'first_name' => 'Ana', 'last_name' => 'Judge', 'email' => 'ana@example.com',
                'role' => 'judge', 'password' => 'a-long-Passw0rd!',
            ])
            ->assertHasNoActionErrors();

        $user = User::where('email', 'ana@example.com')->sole();
        $this->assertSame($this->romania->id, $user->current_team_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('a-long-Passw0rd!', $user->password));
    }

    public function test_an_admin_cannot_hand_out_the_superadmin_role(): void
    {
        $target = $this->user('contestant');
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->callTableAction('edit', $target, ['role' => 'superadmin'])
            ->assertHasTableActionErrors(['role']);

        $this->assertSame('contestant', $target->fresh()->role);
    }

    public function test_an_admin_cannot_edit_or_impersonate_a_superadmin(): void
    {
        $super = $this->user('superadmin');
        $participant = $this->user('contestant');
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->assertTableActionHidden('edit', $super)
            ->assertTableActionHidden('delete', $super)
            ->assertTableActionHidden('viewFrontEndAs', $super)
            ->assertTableActionVisible('viewFrontEndAs', $participant);
    }

    public function test_viewing_the_site_as_a_user_also_gives_a_link_to_open_it(): void
    {
        config(['app.frontend_url' => 'http://localhost:8080']);
        $participant = $this->user('contestant');
        $this->actingInAdmin($this->admin, $this->romania);

        $page = Livewire::test(ManageUsers::class)
            ->callTableAction('viewFrontEndAs', $participant)
            ->assertNotified('Opening the site as '.trim("{$participant->first_name} {$participant->last_name}"));

        // Opened in a new tab, on the site FRONTEND_URL names
        $this->assertMatchesRegularExpression('#http://localhost:8080/ro/impersonate\?code=\w+#', json_encode($page->effects, JSON_UNESCAPED_SLASHES));
    }

    public function test_the_confirmation_email_can_be_sent_again_to_an_unconfirmed_user(): void
    {
        Mail::fake();
        config(['app.frontend_url' => 'http://localhost:8080']);
        $unconfirmed = $this->user('contestant');
        $unconfirmed->forceFill(['email_verified_at' => null, 'email_verification_token' => null])->save();
        $confirmed = $this->user('contestant');
        $this->actingInAdmin($this->user('organizer'), $this->romania);

        Livewire::test(ManageUsers::class)
            ->assertTableActionHidden('resendConfirmation', $confirmed)
            ->callTableAction('resendConfirmation', $unconfirmed)
            ->assertNotified('Confirmation email sent to '.$unconfirmed->email);

        // A token is made if the user had none, and the link opens the user's country site
        $token = $unconfirmed->fresh()->email_verification_token;
        $this->assertNotEmpty($token);
        Mail::assertSent(UserConfirmationMail::class, fn ($mail) => $mail->hasTo($unconfirmed->email)
            && $mail->verificationUrl === "http://localhost:8080/ro/verify-email?token={$token}");
        Mail::assertSentCount(1);
    }

    public function test_resending_says_so_when_the_mail_server_refuses(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        $unconfirmed = $this->user('contestant');
        $unconfirmed->forceFill(['email_verified_at' => null])->save();
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->callTableAction('resendConfirmation', $unconfirmed)
            ->assertNotified('The email could not be sent');
    }

    public function test_organizers_see_users_but_cannot_manage_them(): void
    {
        $participant = $this->user('contestant');
        $this->actingInAdmin($this->user('organizer'), $this->romania);

        Livewire::test(ManageUsers::class)
            ->assertCanSeeTableRecords([$participant])
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $participant);
    }

    public function test_an_edit_without_a_password_keeps_the_old_one(): void
    {
        $target = $this->user('contestant');
        $hash = $target->password;
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageUsers::class)
            ->callTableAction('edit', $target, ['first_name' => 'Renamed', 'password' => ''])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Renamed', $target->fresh()->first_name);
        $this->assertSame($hash, $target->fresh()->password);
    }

    // ------------------------------------------------------------ scores

    protected function contestOf(Team $team): Contest
    {
        $this->actingAs($this->admin); // the contest factory needs a user

        return Contest::factory()->create(['team_id' => $team->id]);
    }

    public function test_scores_are_listed_per_country_and_reopened_by_admins(): void
    {
        $mine = Score::factory()->create(['work_id' => Work::factory()->create(['contest_id' => $this->contestOf($this->romania)->id])->id]);
        $mine->forceFill(['is_finalized' => true])->saveQuietly();
        $foreign = Score::factory()->create(['work_id' => Work::factory()->create(['contest_id' => $this->contestOf($this->hungary)->id])->id]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageScores::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$foreign])
            ->assertActionDoesNotExist('create')
            ->callTableAction('reopen', $mine)
            ->assertNotified('Score reopened');

        $this->assertFalse((bool) $mine->fresh()->is_finalized);
    }

    // ------------------------------------------------------------ diplomas

    public function test_diplomas_are_listed_per_country_with_their_pdf(): void
    {
        $contest = $this->contestOf($this->romania);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        $mine = Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'D']);
        $hu = $this->contestOf($this->hungary);
        $huWork = Work::factory()->create(['contest_id' => $hu->id]);
        $foreign = Diploma::withoutGlobalScopes()->create(['user_id' => $huWork->user_id, 'contest_id' => $hu->id, 'work_id' => $huWork->id, 'description' => 'D']);

        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageDiplomas::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$foreign])
            ->assertTableActionHasUrl('download', route('diploma.download', $mine), $mine);
    }

    public function test_a_diploma_added_by_hand_goes_to_the_works_participant(): void
    {
        $contest = $this->contestOf($this->romania);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        $this->actingInAdmin($this->admin, $this->romania);

        Livewire::test(ManageDiplomas::class)
            ->callAction('create', ['contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'Special prize'])
            ->assertHasNoActionErrors();

        $this->assertSame($work->user_id, Diploma::withoutGlobalScopes()->where('description', 'Special prize')->value('user_id'));
    }
}
