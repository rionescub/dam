<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesVideoHosts;
use Tests\TestCase;

/**
 * The submission form's contest (GET /api/get-contest) and saving a work
 * (POST /api/works) use the same window: the start date and time to the end
 * date and time (a date-only end date: the whole day).
 */
class SubmissionWindowTest extends TestCase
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

        $this->participant = User::factory()->create([
            'role' => 'contestant',
            'current_team_id' => $team->id,
        ]);

        // Dates stored with times of day, as entered in Nova.
        $this->contest = Contest::factory()->create([
            'team_id' => $team->id,
            'start_date' => '2026-09-01 10:00:00',
            'end_date' => '2026-10-14 00:00:00',
            'jury_date' => '2026-10-20 00:00:00',
            'ceremony_date' => '2026-11-07 00:00:00',
        ]);
    }

    protected function submit()
    {
        return $this->actingAs($this->participant)->postJson('/api/works', [
            'title' => 'My river',
            'description' => 'Painted at the Danube.',
            'contest_id' => $this->contest->id,
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
            'age_group' => '10-14',
            'full_name' => 'Ana Pop',
            'type' => 'video',
            'city' => 'Galati',
            'year' => '2026',
        ]);
    }

    /** @return array<string, array{string}> */
    public static function openMoments(): array
    {
        return [
            'start day, at the start time' => ['2026-09-01 10:00:00'],
            'last day of a date-only end date, late evening' => ['2026-10-14 23:30:00'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function closedMoments(): array
    {
        return [
            'day before the start' => ['2026-08-31 23:00:00'],
            'start day, before the start time' => ['2026-09-01 08:00:00'],
            'day after the end' => ['2026-10-15 00:00:01'],
        ];
    }

    #[DataProvider('openMoments')]
    public function test_the_form_gets_the_contest_and_works_are_accepted(string $now): void
    {
        $this->travelTo(Carbon::parse($now));

        $this->actingAs($this->participant)
            ->getJson('/api/get-contest')
            ->assertOk()
            ->assertJsonPath('id', $this->contest->id);

        $this->submit()->assertSuccessful();
        $this->assertDatabaseCount('works', 1);
    }

    #[DataProvider('closedMoments')]
    public function test_the_form_has_no_contest_and_works_are_refused(string $now): void
    {
        $this->travelTo(Carbon::parse($now));

        $this->actingAs($this->participant)
            ->getJson('/api/get-contest')
            ->assertNotFound();

        $this->submit()->assertForbidden();
        $this->assertDatabaseCount('works', 0);
    }

    public function test_an_end_time_closes_submissions_at_that_time(): void
    {
        $this->contest->forceFill(['end_date' => '2026-10-14 12:00:00'])->save();

        $this->travelTo(Carbon::parse('2026-10-14 11:59:00'));
        $this->actingAs($this->participant)->getJson('/api/get-contest')->assertOk();

        $this->travelTo(Carbon::parse('2026-10-14 12:00:01'));
        $this->actingAs($this->participant)->getJson('/api/get-contest')->assertNotFound();
        $this->submit()->assertForbidden();
    }
}
