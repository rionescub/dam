<?php

namespace Tests\Feature;

use App\Mail\WorkConfirmationMail;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Submitting and viewing works, and the contests and diplomas lists, each
 * limited to the user's team and own records.
 */
class WorksContestsDiplomasApiTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $participant;

    protected Contest $contest;

    protected Contest $foreignContest;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-10-01 12:00:00'));

        $this->romania = Team::factory()->create(['link' => 'ro']);
        $this->hungary = Team::factory()->create(['link' => 'hu']);
        $this->participant = $this->user('contestant');

        $dates = [
            'start_date' => '2026-09-01', 'end_date' => '2026-10-14',
            'jury_date' => '2026-10-20', 'ceremony_date' => '2026-11-07',
        ];
        $this->contest = Contest::factory()->create(['team_id' => $this->romania->id] + $dates);
        $this->foreignContest = Contest::factory()->create(['team_id' => $this->hungary->id] + $dates);
    }

    protected function user(string $role, ?Team $team = null): User
    {
        return User::factory()->create(['role' => $role, 'current_team_id' => ($team ?? $this->romania)->id]);
    }

    protected function submission(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Apus la Dunăre',
            'description' => 'Painted at Galați.',
            'contest_id' => $this->contest->id,
            'file' => UploadedFile::fake()->image('sunset.jpg'),
            'age_group' => '10-14',
            'full_name' => 'Ana Pop',
            'type' => 'photo',
            'city' => 'Galati',
            'year' => '5th grade',
        ], $overrides);
    }

    public function test_a_participant_submits_a_work_with_its_file_and_details(): void
    {
        $response = $this->actingAs($this->participant)
            ->post('/api/works', $this->submission(), ['Accept' => 'application/json'])
            ->assertCreated();

        $work = Work::findOrFail($response->json('work.id'));
        $this->assertSame($this->participant->id, $work->user_id);
        $this->assertStringStartsWith("works/{$this->contest->id}/", $work->file_path);
        Storage::disk('public')->assertExists($work->file_path);
        $this->assertSame('Ana Pop', $work->details->full_name);
        $this->assertSame('10-14', $work->details->age_group);
        Mail::assertSent(WorkConfirmationMail::class, fn ($mail) => $mail->hasTo($this->participant->email));
    }

    public function test_a_work_cannot_be_submitted_to_another_teams_contest(): void
    {
        $this->actingAs($this->participant)
            ->post('/api/works', $this->submission(['contest_id' => $this->foreignContest->id]), ['Accept' => 'application/json'])
            ->assertNotFound();

        $this->assertSame(0, Work::withoutGlobalScopes()->count());
    }

    public function test_a_submission_needs_its_required_fields_and_an_allowed_file(): void
    {
        $this->actingAs($this->participant)
            ->post('/api/works', $this->submission([
                'title' => '',
                'file' => UploadedFile::fake()->create('virus.exe', 10),
            ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'file']);
    }

    public function test_a_participant_sees_only_their_own_works(): void
    {
        $own = Work::factory()->create(['contest_id' => $this->contest->id, 'user_id' => $this->participant->id]);
        $other = Work::factory()->create(['contest_id' => $this->contest->id]);

        $this->actingAs($this->participant)->getJson("/api/works/{$own->id}")->assertOk();
        $this->actingAs($this->participant)->getJson("/api/works/{$other->id}")->assertForbidden();

        $this->actingAs($this->participant)->getJson('/api/user/artworks')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $own->id)
            ->assertJsonPath('0.contest.name', $this->contest->name);

        $this->actingAs($this->participant)->getJson('/api/works')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    }

    public function test_each_of_my_works_says_where_it_stands(): void
    {
        $work = Work::factory()->create(['contest_id' => $this->contest->id, 'user_id' => $this->participant->id]);
        $mine = fn () => $this->actingAs($this->participant)->getJson('/api/user/artworks')->assertOk();

        // 1 October: submissions open until the end of 14 October
        $mine()->assertJsonPath('0.status.state', 'received')
            ->assertJsonPath('0.status.at', Carbon::parse('2026-10-14')->endOfDay()->toIso8601String())
            ->assertJsonMissingPath('0.contest.end_date');

        $this->travelTo(Carbon::parse('2026-10-25 12:00:00'));
        $mine()->assertJsonPath('0.status.state', 'judging');

        $this->contest->forceFill(['results_calculated_at' => now()])->save();
        $mine()->assertJsonPath('0.status.state', 'finished');

        Diploma::create(['user_id' => $this->participant->id, 'contest_id' => $this->contest->id, 'work_id' => $work->id, 'description' => 'Locul 1']);
        $mine()->assertJsonPath('0.status.state', 'diploma');
    }

    public function test_a_judge_sees_works_of_their_team_only(): void
    {
        $work = Work::factory()->create(['contest_id' => $this->contest->id]);
        $foreign = Work::factory()->create(['contest_id' => $this->foreignContest->id]);
        $judge = $this->user('judge');

        $this->actingAs($judge)->getJson("/api/works/{$work->id}")->assertOk();
        $this->actingAs($judge)->getJson("/api/works/{$foreign->id}")->assertNotFound();
    }

    public function test_contests_are_listed_for_the_users_team_only(): void
    {
        $this->actingAs($this->participant)->getJson('/api/contests')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->contest->id);

        $this->actingAs($this->participant)->getJson("/api/contests/{$this->contest->id}")->assertOk();
        $this->actingAs($this->participant)->getJson("/api/contests/{$this->foreignContest->id}")->assertNotFound();
    }

    public function test_diplomas_are_listed_for_their_owner_only(): void
    {
        $own = Work::factory()->create(['contest_id' => $this->contest->id, 'user_id' => $this->participant->id]);
        $other = Work::factory()->create(['contest_id' => $this->contest->id]);
        $mine = Diploma::create(['user_id' => $this->participant->id, 'contest_id' => $this->contest->id, 'work_id' => $own->id, 'description' => 'D']);
        Diploma::create(['user_id' => $other->user_id, 'contest_id' => $this->contest->id, 'work_id' => $other->id, 'description' => 'D']);

        $this->actingAs($this->participant)->getJson('/api/diplomas')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $mine->id);
    }
}
