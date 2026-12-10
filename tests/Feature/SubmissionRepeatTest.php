<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\FakesVideoHosts;
use Tests\TestCase;

/**
 * A work sent again (slow upload, reload) is answered as saved but not stored
 * or mailed twice. Another title or author is a new work.
 */
class SubmissionRepeatTest extends TestCase
{
    use FakesVideoHosts, RefreshDatabase;

    protected User $participant;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePlayableYoutube();

        Mail::fake();

        $team = Team::factory()->create(['link' => 'ro']);
        $this->participant = User::factory()->create(['role' => 'contestant', 'current_team_id' => $team->id]);
        $this->contest = Contest::factory()->create([
            'team_id' => $team->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'jury_date' => now()->addWeeks(2),
            'ceremony_date' => now()->addWeeks(3),
        ]);
    }

    protected function submit(array $overrides = [])
    {
        return $this->actingAs($this->participant)->postJson('/api/works', $overrides + [
            'title' => 'My river',
            'description' => 'Painted at the Danube.',
            'contest_id' => $this->contest->id,
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
            'age_group' => '6-11',
            'full_name' => 'Ana Pop',
            'type' => 'video',
            'city' => 'Galati',
            'year' => '2026',
        ]);
    }

    public function test_the_same_work_sent_twice_is_stored_once(): void
    {
        $first = $this->submit()->assertCreated()->json('work.id');

        $this->submit(['title' => '  my RIVER '])
            ->assertOk()
            ->assertJsonPath('work.id', $first)
            ->assertJsonPath('repeat', true);

        $this->assertDatabaseCount('works', 1);
        $this->assertDatabaseCount('work_details', 1);
    }

    public function test_another_title_or_author_is_a_new_work(): void
    {
        $this->submit()->assertCreated();
        $this->submit(['title' => 'My lake'])->assertCreated();
        $this->submit(['full_name' => 'Dan Ilie'])->assertCreated();

        $this->assertDatabaseCount('works', 3);
    }

    public function test_the_same_title_a_day_later_is_a_new_work(): void
    {
        $this->submit()->assertCreated();

        $this->travel(25)->hours();
        $this->submit()->assertCreated();

        $this->assertDatabaseCount('works', 2);
    }
}
