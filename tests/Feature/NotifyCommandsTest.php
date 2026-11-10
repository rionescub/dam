<?php

namespace Tests\Feature;

use App\Mail\ContestEnded;
use App\Mail\NewContestAdded;
use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * contest:notify-end and contest:notify-new can be limited to one country
 * with --team, or to one contest on any date with --contest.
 */
class NotifyCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        User::factory()->create();

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);
    }

    /** A contest of $team with one user on the contest and in the team. */
    protected function contest(Team $team, array $attributes = []): Contest
    {
        $contest = Contest::factory()->create(['team_id' => $team->id] + $attributes);

        $user = User::factory()->create(['current_team_id' => $team->id]);
        $contest->users()->attach($user);
        $team->users()->attach($user);

        return $contest;
    }

    protected function assertEndMailsFor(Contest ...$contests): void
    {
        $ids = collect($contests)->pluck('id');

        // Each of these contests was mailed, and no other contest was.
        foreach ($contests as $contest) {
            Mail::assertSent(ContestEnded::class, fn ($mail) => $mail->contest->is($contest));
        }
        Mail::assertNotSent(ContestEnded::class, fn ($mail) => ! $ids->contains($mail->contest->id));
    }

    protected function assertNewMailsFor(Contest ...$contests): void
    {
        $ids = collect($contests)->pluck('id');

        // Each of these contests was mailed, and no other contest was.
        foreach ($contests as $contest) {
            Mail::assertSent(NewContestAdded::class, fn ($mail) => $mail->contest->is($contest));
        }
        Mail::assertNotSent(NewContestAdded::class, fn ($mail) => ! $ids->contains($mail->contest->id));
    }

    public function test_notify_end_without_options_mails_every_contest_ending_today(): void
    {
        $ro = $this->contest($this->romania, ['end_date' => today()]);
        $hu = $this->contest($this->hungary, ['end_date' => today()]);
        $this->contest($this->romania, ['end_date' => today()->subDay()]);

        $this->artisan('contest:notify-end')->assertSuccessful();

        $this->assertEndMailsFor($ro, $hu);
    }

    public function test_notify_end_team_option_only_mails_that_team(): void
    {
        $ro = $this->contest($this->romania, ['end_date' => today()]);
        $this->contest($this->hungary, ['end_date' => today()]);

        $this->artisan('contest:notify-end', ['--team' => 'ro'])->assertSuccessful();

        $this->assertEndMailsFor($ro);
    }

    public function test_notify_end_contest_option_mails_that_contest_on_any_date(): void
    {
        $past = $this->contest($this->romania, ['end_date' => today()->subWeek()]);
        $this->contest($this->romania, ['end_date' => today()]);

        $this->artisan('contest:notify-end', ['--contest' => $past->id])->assertSuccessful();

        $this->assertEndMailsFor($past);
    }

    public function test_notify_new_team_option_only_mails_that_team(): void
    {
        $ro = $this->contest($this->romania);
        $this->contest($this->hungary);

        $this->artisan('contest:notify-new', ['--team' => 'ro'])->assertSuccessful();

        $this->assertNewMailsFor($ro);
    }

    public function test_notify_new_contest_option_mails_that_contest_whenever_it_was_added(): void
    {
        $this->travel(-10)->days();
        $old = $this->contest($this->romania);
        $this->travelBack();
        $this->contest($this->romania);

        $this->artisan('contest:notify-new', ['--contest' => $old->id])->assertSuccessful();

        $this->assertNewMailsFor($old);
    }

    public function test_an_unknown_team_fails_without_mailing(): void
    {
        $this->contest($this->romania, ['end_date' => today()]);

        $this->artisan('contest:notify-end', ['--team' => 'xx'])
            ->expectsOutput("Team 'xx' not found.")
            ->assertFailed();

        $this->artisan('contest:notify-new', ['--team' => 'xx'])->assertFailed();

        Mail::assertNothingSent();
    }
}
